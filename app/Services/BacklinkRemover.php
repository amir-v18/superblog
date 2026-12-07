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
use DOMText;
use DOMXPath;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Throwable;

/**
 * Removes a departing customer's backlinks by URL host: "kund.se" and "www.kund.se" are the same customer, other
 * subdomains are other hosts. Product URLs compare with CustomerUrl (scheme, www and a trailing slash do not matter).
 *
 * Product/service links lose the whole sentence around their anchor; other matching links are unwrapped and keep
 * their text. Saved ArticleLinks to the host are deleted. The working copy and the frozen public snapshot are
 * cleaned separately, so live links disappear without publishing unrelated working changes. If a product/service
 * sentence cannot be removed safely, the article becomes a draft, is unselected, and gets a warning.
 */
class BacklinkRemover
{
    private const HOST_PATTERN = '/^(?:[a-z0-9](?:[a-z0-9-]{0,61}[a-z0-9])?\.)+[a-z](?:[a-z0-9-]{0,61}[a-z0-9])?$/';

    private const PRODUCT_TYPES = ['product', 'service'];

    public function __construct(
        private readonly ArticleContentDocument $documents,
        private readonly ArticleHtmlSanitizer $htmlSanitizer,
        private readonly WarningRecorder $warnings,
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
     * @return Collection<int, array{article: Article, saved_links: int, product_links: int, text_links: int, live: bool}>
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

    /** @return array{cleaned: int, withdrawn: int} */
    public function remove(User $user, string $host): array
    {
        $cleaned = 0;
        $withdrawn = 0;

        foreach ($this->candidateQuery($user, $host)->pluck('id') as $articleId) {
            $result = DB::transaction(fn (): ?bool => $this->cleanArticle((int) $articleId, $host));

            if ($result === null) {
                continue;
            }

            $cleaned++;
            $withdrawn += $result ? 0 : 1;
        }

        return ['cleaned' => $cleaned, 'withdrawn' => $withdrawn];
    }

    /** @return bool|null null when nothing matched, true when clean, false when anchor text remained */
    private function cleanArticle(int $articleId, string $host): ?bool
    {
        $article = Article::query()->lockForUpdate()->with('articleLinks')->find($articleId);
        if (! $article) {
            return null;
        }

        $format = $article->content_format instanceof ArticleContentFormat ? $article->content_format->value : (string) $article->content_format;
        $savedLinks = $article->articleLinks->filter(fn (ArticleLink $link): bool => $this->matchesHost($link->url, $host));
        $working = $this->cleanVersion(
            (string) $article->content,
            $format,
            $host,
            $savedLinks->map(fn (ArticleLink $link): array => ['type' => $link->type, 'url' => $link->url, 'anchor_text' => $link->anchor_text])->all(),
        );

        $snapshot = $article->published_snapshot;
        $live = null;
        if (is_array($snapshot)) {
            $liveLinks = collect($snapshot['article_links'] ?? []);
            [$removedLive, $keptLive] = $liveLinks->partition(fn (array $link): bool => $this->matchesHost($link['url'] ?? null, $host));
            $live = $this->cleanVersion((string) ($snapshot['content'] ?? ''), (string) ($snapshot['content_format'] ?? 'legacy_html'), $host, $removedLive->all());
            $live['links_removed'] = $removedLive->isNotEmpty();
            $snapshot['content'] = $live['content'];
            $snapshot['article_links'] = $keptLive->values()->all();
        }

        $liveChanged = $live && ($live['changed'] || $live['links_removed']);
        if (! $working['changed'] && $savedLinks->isEmpty() && ! $liveChanged) {
            return null;
        }

        $article->articleLinks()->whereKey($savedLinks->modelKeys())->delete();
        $article->content = $working['content'];

        if ($liveChanged) {
            $article->published_snapshot = $snapshot;
            // A changed public version is a reader-facing content change.
            if ($article->status === 'published') {
                $article->content_modified_at = now();
            }
        }

        $remaining = array_values(array_unique([...$working['remaining'], ...($live['remaining'] ?? [])]));
        $wasPublished = $article->status === 'published';

        if ($remaining !== []) {
            // Withdrawal keeps published_at and the snapshot, like a normal withdrawal from Innehåll.
            $article->status = $article->status === 'published' ? 'draft' : $article->status;
            $article->is_selected_for_publication = false;
        }

        $article->save();

        if ($remaining !== []) {
            $this->warnings->backlinkCleanupFailed($article, $host, $remaining, $wasPublished);

            return false;
        }

        return true;
    }

    /**
     * @param  array<int, array{type?: string, url?: string, anchor_text?: string}>  $removedLinks  saved links to the host
     * @return array{content: string, changed: bool, remaining: list<string>}
     */
    private function cleanVersion(string $content, string $format, string $host, array $removedLinks): array
    {
        $productUrls = collect($removedLinks)
            ->filter(fn (array $link): bool => in_array($link['type'] ?? null, self::PRODUCT_TYPES, true))
            ->pluck('url')->map(fn ($url): ?string => CustomerUrl::key((string) $url))->filter()->unique()->values()->all();

        $failedUrls = [];
        $cleaned = $format === ArticleContentFormat::BlocksV1->value
            ? $this->cleanBlocksContent($content, $host, $productUrls, $failedUrls)
            : $this->cleanLegacyContent($content, $host, $productUrls, $failedUrls);

        // Only a product/service sentence that could not be removed counts as a failed cleanup. Brand and other
        // link texts are meant to stay, and the same words elsewhere in the article are ordinary text.
        $remaining = collect($removedLinks)
            ->filter(fn (array $link): bool => in_array(CustomerUrl::key((string) ($link['url'] ?? '')), $failedUrls, true))
            ->map(fn (array $link): string => trim((string) ($link['anchor_text'] ?? '')) ?: (string) $link['url'])
            ->unique()->values()->all();

        return ['content' => $cleaned, 'changed' => $cleaned !== $content, 'remaining' => $remaining];
    }

    /**
     * @param  list<string>  $productUrls
     * @param  list<string>  $failedUrls  product hrefs whose sentence could not be removed
     */
    private function cleanBlocksContent(string $content, string $host, array $productUrls, array &$failedUrls): string
    {
        try {
            $document = $this->documents->deserialize($content);
        } catch (Throwable) {
            $failedUrls = $productUrls;

            return $content;
        }

        try {
            return $this->documents->serialize($this->cleanBlocks($document, $host, $productUrls, removeSentences: true));
        } catch (ValidationException) {
            // Removing a sentence would leave an invalid article (for example an empty introduction with nothing
            // to promote). Unwrap the links only and send the article to a human.
            $failedUrls = array_values(array_intersect($productUrls, array_map(fn (string $href): ?string => CustomerUrl::key($href), $this->hrefs($content, ArticleContentFormat::BlocksV1->value))));

            return $this->documents->serialize($this->cleanBlocks($document, $host, $productUrls, removeSentences: false));
        }
    }

    /**
     * @param  array{version: int, blocks: list<array<string, mixed>>}  $document
     * @param  list<string>  $productUrls
     * @return array{version: int, blocks: list<array<string, mixed>>}
     */
    private function cleanBlocks(array $document, string $host, array $productUrls, bool $removeSentences): array
    {
        $blocks = [];

        foreach ($document['blocks'] as $block) {
            if (isset($block['runs'])) {
                $runs = $this->cleanRuns($block['runs'], $host, $removeSentences ? $productUrls : []);
                $emptied = ! $this->runsHaveText($runs) && $this->runsHaveText($block['runs']);
                $block['runs'] = $runs;

                if ($emptied && $block['type'] !== 'introduction') {
                    continue;
                }
            } elseif (($block['type'] ?? null) === 'list') {
                $items = [];
                foreach ($block['items'] as $item) {
                    $runs = $this->cleanRuns($item['runs'], $host, $removeSentences ? $productUrls : []);
                    if (! $this->runsHaveText($runs) && $this->runsHaveText($item['runs'])) {
                        continue;
                    }
                    $item['runs'] = $runs;
                    $items[] = $item;
                }

                if ($items === []) {
                    continue;
                }
                $block['items'] = $items;
            }

            $blocks[] = $block;
        }

        // A removed introduction sentence can leave it empty; the next paragraph then becomes the introduction.
        if (($blocks[0]['type'] ?? null) === 'introduction' && ! $this->runsHaveText($blocks[0]['runs'])
            && ($blocks[1]['type'] ?? null) === 'paragraph') {
            array_shift($blocks);
            $blocks[0]['type'] = 'introduction';
        }

        return ['version' => $document['version'], 'blocks' => $blocks];
    }

    /**
     * @param  list<array<string, mixed>>  $runs
     * @param  list<string>  $productUrls  hrefs whose whole sentence is removed
     * @return list<array<string, mixed>>
     */
    private function cleanRuns(array $runs, string $host, array $productUrls): array
    {
        // Remove one product sentence at a time, since offsets change after each cut.
        while (true) {
            $text = '';
            $range = null;
            foreach ($runs as $run) {
                $length = strlen((string) $run['text']);
                if ($range === null && $length > 0 && isset($run['href']) && in_array(CustomerUrl::key((string) $run['href']), $productUrls, true)) {
                    $range = [strlen($text), strlen($text) + $length];
                }
                $text .= (string) $run['text'];
            }

            if ($range === null) {
                break;
            }

            [$start, $end] = $this->sentenceRange($text, $range[0], $range[1]);
            $runs = $this->cutRuns($runs, $start, $end);
        }

        foreach ($runs as $index => $run) {
            if (isset($run['href']) && $this->matchesHost((string) $run['href'], $host)) {
                unset($runs[$index]['href']);
            }
        }

        return $this->tidyRuns(array_values($runs));
    }

    /** @return array{0: int, 1: int} byte range of the sentence that contains [$start, $end) */
    private function sentenceRange(string $text, int $start, int $end): array
    {
        $sentenceStart = 0;
        if (preg_match_all('/[.!?…]["”’)]*\s+|\n/u', substr($text, 0, $start), $matches, PREG_OFFSET_CAPTURE)) {
            $last = end($matches[0]);
            $sentenceStart = $last[1] + strlen($last[0]);
        }

        $sentenceEnd = strlen($text);
        if (preg_match('/[.!?…]+["”’)]*(?:[ \t]+|$)|(?=\n)/u', $text, $match, PREG_OFFSET_CAPTURE, max($start, $end - 1))) {
            $sentenceEnd = $match[0][1] + strlen($match[0][0]);
        }

        return [$sentenceStart, max($sentenceEnd, $end)];
    }

    /**
     * Cut the byte range [$start, $end) out of the runs; the sentence range always covers the whole anchor run.
     *
     * @param  list<array<string, mixed>>  $runs
     * @return list<array<string, mixed>>
     */
    private function cutRuns(array $runs, int $start, int $end): array
    {
        $position = 0;
        $result = [];

        foreach ($runs as $run) {
            $text = (string) $run['text'];
            $length = strlen($text);
            $runStart = $position;
            $position += $length;

            $left = substr($text, 0, max(0, min($length, $start - $runStart)));
            $right = $end - $runStart < $length ? substr($text, max(0, $end - $runStart)) : '';
            $run['text'] = $left.$right;
            // Drop emptied runs, so a cut-out product link can never be found again.
            if ($run['text'] !== '') {
                $result[] = $run;
            }
        }

        return $result;
    }

    /**
     * @param  list<array<string, mixed>>  $runs
     * @return list<array<string, mixed>>
     */
    private function tidyRuns(array $runs): array
    {
        $runs = array_values(array_filter($runs, fn (array $run): bool => (string) $run['text'] !== ''));
        if ($runs === []) {
            return [];
        }

        $runs[0]['text'] = ltrim((string) $runs[0]['text'], " \t");
        $last = count($runs) - 1;
        $runs[$last]['text'] = rtrim((string) $runs[$last]['text'], " \t");

        $runs = array_values(array_filter($runs, fn (array $run): bool => (string) $run['text'] !== ''));

        // A paragraph needs at least one run, even when it is empty.
        return $runs === [] ? [['text' => '', 'marks' => [], 'size' => 'normal']] : $runs;
    }

    /** @param list<array<string, mixed>> $runs */
    private function runsHaveText(array $runs): bool
    {
        return trim(implode('', array_map(fn (array $run): string => (string) $run['text'], $runs))) !== '';
    }

    /**
     * @param  list<string>  $productUrls
     * @param  list<string>  $failedUrls  product hrefs whose sentence could not be removed
     */
    private function cleanLegacyContent(string $content, string $host, array $productUrls, array &$failedUrls): string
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
                $parent = $link->parentNode;
                $isProduct = in_array(CustomerUrl::key($link->getAttribute('href')), $productUrls, true);

                if ($isProduct && $parent instanceof DOMElement && $this->onlyTextAround($parent, $link)) {
                    $before = '';
                    foreach ($parent->childNodes as $child) {
                        if ($child->isSameNode($link)) {
                            break;
                        }
                        $before .= $child->textContent;
                    }
                    $text = $parent->textContent;
                    [$start, $end] = $this->sentenceRange($text, strlen($before), strlen($before) + strlen($link->textContent));
                    $remaining = trim(substr($text, 0, $start).substr($text, $end));

                    if ($remaining === '' && in_array(strtolower($parent->tagName), ['p', 'li', 'h2', 'h3'], true)) {
                        $parent->parentNode?->removeChild($parent);
                    } else {
                        $parent->textContent = $remaining;
                    }

                    continue;
                }

                if ($isProduct) {
                    // Formatting around the link makes sentence removal unsafe; unwrap it and flag the article.
                    $failedUrls[] = (string) CustomerUrl::key($link->getAttribute('href'));
                }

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

    /** Sentence removal in legacy HTML is safe only when the paragraph is plain text around the link. */
    private function onlyTextAround(DOMElement $parent, DOMElement $link): bool
    {
        foreach ($parent->childNodes as $child) {
            if (! $child instanceof DOMText && ! $child->isSameNode($link)) {
                return false;
            }
        }

        foreach ($link->childNodes as $child) {
            if (! $child instanceof DOMText) {
                return false;
            }
        }

        return true;
    }

    private function matchesHost(?string $url, string $host): bool
    {
        $urlHost = parse_url(trim((string) $url), PHP_URL_HOST);

        return is_string($urlHost) && CustomerUrl::host($urlHost) === $host;
    }

    /** @return array{article: Article, saved_links: int, product_links: int, text_links: int, live: bool} */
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
            'product_links' => $saved->whereIn('type', self::PRODUCT_TYPES)->count(),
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
