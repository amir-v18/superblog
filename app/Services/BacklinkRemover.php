<?php

namespace App\Services;

use App\Enums\ArticleContentFormat;
use App\Models\Article;
use App\Models\ArticleLink;
use App\Models\Superblog;
use App\Models\User;
use App\Support\ArticleContentDocument;
use App\Support\ArticleHtmlSanitizer;
use App\Support\CustomerUrl;
use DOMDocument;
use DOMElement;
use DOMXPath;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Throwable;

/**
 * Removes a departing customer's backlinks by URL host: "kund.se" and "www.kund.se" are the same customer, other
 * subdomains are other hosts. Product URLs compare with CustomerUrl (scheme, www and a trailing slash do not matter).
 *
 * Every matching link is unwrapped: the link goes, its text and the sentence around it stay (decided 9 December
 * 2026; before that, a product link's whole sentence was removed). Saved ArticleLinks to the host are deleted. The
 * working copy and the frozen public snapshot are cleaned separately, so live links disappear without publishing
 * unrelated working changes. Unwrapping cannot fail, so an article keeps its publication state.
 */
class BacklinkRemover
{
    private const HOST_PATTERN = '/^(?:[a-z0-9](?:[a-z0-9-]{0,61}[a-z0-9])?\.)+[a-z](?:[a-z0-9-]{0,61}[a-z0-9])?$/';

    public function __construct(
        private readonly ArticleContentDocument $documents,
        private readonly ArticleHtmlSanitizer $htmlSanitizer,
    ) {}

    /** Accepts "kund.se", "www.kund.se" or a full URL and returns the lowercase host without www, or null. */
    public static function normalizeHost(?string $input): ?string
    {
        $input = trim((string) $input);
        if ($input === '') {
            return null;
        }

        $host = parse_url(str_contains($input, '://') ? $input : 'https://'.$input, PHP_URL_HOST);
        $host = is_string($host) ? (string) CustomerUrl::host($host) : '';

        return preg_match(self::HOST_PATTERN, $host) === 1 ? $host : null;
    }

    /**
     * Articles the user may manage that link to the host, with what was found.
     *
     * @return Collection<int, array{article: Article, saved_links: int, text_links: int, live: bool}>
     */
    public function preview(User $user, string $host): Collection
    {
        return $this->candidateQuery($user, $host)
            ->with(['superblog:id,name', 'articleLinks'])
            ->orderBy('superblog_id')->orderByDesc('id')
            ->get()
            ->map(fn (Article $article): array => $this->findings($article, $host))
            ->filter(fn (array $finding): bool => $finding['saved_links'] + $finding['text_links'] > 0 || $finding['live'])
            ->values();
    }

    /** @return int the number of articles that had links to the host */
    public function remove(User $user, string $host): int
    {
        $cleaned = 0;

        foreach ($this->candidateQuery($user, $host)->pluck('id') as $articleId) {
            $cleaned += DB::transaction(fn (): bool => $this->cleanArticle((int) $articleId, $host)) ? 1 : 0;
        }

        return $cleaned;
    }

    /** @return bool false when nothing matched */
    private function cleanArticle(int $articleId, string $host): bool
    {
        $article = Article::query()->lockForUpdate()->with('articleLinks')->find($articleId);
        if (! $article) {
            return false;
        }

        $format = $article->content_format instanceof ArticleContentFormat ? $article->content_format->value : (string) $article->content_format;
        $savedLinks = $article->articleLinks->filter(fn (ArticleLink $link): bool => $this->matchesHost($link->url, $host));
        $working = $this->cleanVersion((string) $article->content, $format, $host);

        $snapshot = $article->published_snapshot;
        $liveChanged = false;
        if (is_array($snapshot)) {
            $liveLinks = collect($snapshot['article_links'] ?? []);
            [$removedLive, $keptLive] = $liveLinks->partition(fn (array $link): bool => $this->matchesHost($link['url'] ?? null, $host));
            $liveContent = (string) ($snapshot['content'] ?? '');
            $cleanedLive = $this->cleanVersion($liveContent, (string) ($snapshot['content_format'] ?? 'legacy_html'), $host);
            $liveChanged = $cleanedLive !== $liveContent || $removedLive->isNotEmpty();
            $snapshot['content'] = $cleanedLive;
            $snapshot['article_links'] = $keptLive->values()->all();
        }

        if ($working === (string) $article->content && $savedLinks->isEmpty() && ! $liveChanged) {
            return false;
        }

        $article->articleLinks()->whereKey($savedLinks->modelKeys())->delete();
        $article->content = $working;

        if ($liveChanged) {
            $article->published_snapshot = $snapshot;
            // A changed public version is a reader-facing content change.
            if ($article->status === 'published') {
                $article->content_modified_at = now();
            }
        }

        $article->save();

        return true;
    }

    private function cleanVersion(string $content, string $format, string $host): string
    {
        if ($format !== ArticleContentFormat::BlocksV1->value) {
            return $this->cleanLegacyContent($content, $host);
        }

        try {
            $document = $this->documents->deserialize($content);
        } catch (Throwable) {
            return $content;
        }

        $changed = false;
        $unwrap = function (array $runs) use ($host, &$changed): array {
            foreach ($runs as $index => $run) {
                if (isset($run['href']) && $this->matchesHost((string) $run['href'], $host)) {
                    unset($runs[$index]['href']);
                    $changed = true;
                }
            }

            return $runs;
        };

        foreach ($document['blocks'] as &$block) {
            if (isset($block['runs'])) {
                $block['runs'] = $unwrap($block['runs']);
            }
            foreach ($block['items'] ?? [] as $itemIndex => $item) {
                $block['items'][$itemIndex]['runs'] = $unwrap($item['runs']);
            }
        }
        unset($block);

        // Unchanged documents keep their stored bytes, so they never count as a change.
        return $changed ? $this->documents->serialize($document) : $content;
    }

    private function cleanLegacyContent(string $content, string $host): string
    {
        if (! str_contains(strtolower($content), strtolower($host))) {
            return $content;
        }

        $document = new DOMDocument('1.0', 'UTF-8');
        $previous = libxml_use_internal_errors(true);

        try {
            $loaded = $document->loadHTML(
                '<!DOCTYPE html><html><head><meta charset="UTF-8"></head><body><div id="backlink-root">'.$content.'</div></body></html>',
                LIBXML_NONET | LIBXML_NOERROR | LIBXML_NOWARNING,
            );
            if (! $loaded) {
                return $content;
            }

            $root = $document->getElementById('backlink-root');
            if (! $root instanceof DOMElement) {
                return $content;
            }

            $changed = false;
            foreach (iterator_to_array((new DOMXPath($document))->query('.//a[@href]', $root)) as $link) {
                if (! $link instanceof DOMElement || ! $this->matchesHost($link->getAttribute('href'), $host)) {
                    continue;
                }

                $changed = true;
                while ($link->firstChild) {
                    $link->parentNode?->insertBefore($link->firstChild, $link);
                }
                $link->parentNode?->removeChild($link);
            }

            if (! $changed) {
                return $content;
            }

            $html = '';
            foreach ($root->childNodes as $child) {
                $html .= $document->saveHTML($child) ?: '';
            }

            return $this->htmlSanitizer->sanitize($html);
        } finally {
            libxml_clear_errors();
            libxml_use_internal_errors($previous);
        }
    }

    private function matchesHost(?string $url, string $host): bool
    {
        $urlHost = parse_url(trim((string) $url), PHP_URL_HOST);

        return is_string($urlHost) && CustomerUrl::host($urlHost) === $host;
    }

    /** @return array{article: Article, saved_links: int, text_links: int, live: bool} */
    private function findings(Article $article, string $host): array
    {
        $saved = $article->articleLinks->filter(fn (ArticleLink $link): bool => $this->matchesHost($link->url, $host));
        $format = $article->content_format instanceof ArticleContentFormat ? $article->content_format->value : (string) $article->content_format;
        $snapshot = is_array($article->published_snapshot) ? $article->published_snapshot : null;
        $live = $snapshot !== null && (
            collect($snapshot['article_links'] ?? [])->contains(fn (array $link): bool => $this->matchesHost($link['url'] ?? null, $host))
            || collect($this->hrefs((string) ($snapshot['content'] ?? ''), (string) ($snapshot['content_format'] ?? '')))->contains(fn (string $href): bool => $this->matchesHost($href, $host))
        );

        return [
            'article' => $article,
            'saved_links' => $saved->count(),
            'text_links' => collect($this->hrefs((string) $article->content, $format))->filter(fn (string $href): bool => $this->matchesHost($href, $host))->count(),
            'live' => $live,
        ];
    }

    /** @return list<string> */
    private function hrefs(string $content, string $format): array
    {
        if ($format === ArticleContentFormat::BlocksV1->value) {
            try {
                $document = $this->documents->deserialize($content);
            } catch (Throwable) {
                return [];
            }

            $hrefs = [];
            foreach ($document['blocks'] as $block) {
                $runs = $block['runs'] ?? [];
                foreach ($block['items'] ?? [] as $item) {
                    $runs = [...$runs, ...$item['runs']];
                }
                foreach ($runs as $run) {
                    if (isset($run['href'])) {
                        $hrefs[] = (string) $run['href'];
                    }
                }
            }

            return $hrefs;
        }

        preg_match_all('/<a\b[^>]*\bhref\s*=\s*(["\'])(.*?)\1/i', $content, $matches);

        return array_map(fn (string $href): string => html_entity_decode($href, ENT_QUOTES | ENT_HTML5, 'UTF-8'), $matches[2]);
    }

    private function candidateQuery(User $user, string $host)
    {
        // A cheap LIKE prefilter; exact host matching happens in PHP. Hosts are validated to [a-z0-9.-].
        $like = '%'.$host.'%';

        return Article::query()
            ->whereIn('superblog_id', Superblog::accessibleTo($user)->select('id'))
            ->where(fn ($query) => $query
                ->whereHas('articleLinks', fn ($links) => $links->where('url', 'like', $like))
                ->orWhere('content', 'like', $like)
                ->orWhere('published_snapshot', 'like', $like));
    }
}
