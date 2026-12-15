<?php

namespace App\Support;

use App\Enums\ArticleContentFormat;
use App\Models\Article;
use App\Models\RssItem;
use App\Models\Superblog;
use Illuminate\Support\Carbon;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

/**
 * Renders one article page with its Superblog's template. The public page passes the published snapshot; the
 * admin preview passes either that same snapshot or the working version of a selected draft.
 */
class ArticlePage
{
    public function __construct(
        private readonly ArticleHtmlSanitizer $htmlSanitizer,
        private readonly ArticleContentDocument $documents,
        private readonly ArticleContentHtmlRenderer $renderer,
    ) {}

    /** @param  array<string, mixed>  $snapshot */
    public function view(Superblog $superblog, Article $article, array $snapshot, bool $isPreview): View
    {
        $imageUrl = match (true) {
            ! $article->image => null,
            $isPreview => route('admin.superblogs.articles.image', [$superblog, $article]),
            default => PublicSite::imageUrl($superblog, $article->published_slug),
        };

        $template = $superblog->template;
        $templates = config('templates.list', []);
        $articleView = $templates[(string) $template?->seed_key]['article_view']
            ?? $templates[config('templates.default')]['article_view']
            ?? 'templates.news.article';

        return view($articleView, [
            'article' => $this->articleViewData($superblog, $article, $snapshot, $imageUrl),
            'theme' => Theme::forSuperblog($superblog),
            'siteName' => $superblog->name,
            'homeUrl' => $isPreview
                ? route('admin.superblogs.preview', $superblog)
                : PublicSite::homeUrl($superblog),
            'isPreview' => $isPreview,
            'pageLinks' => MagazinePages::links($superblog, $isPreview),
            'searchUrl' => ArticleSearch::url($superblog, $isPreview),
            'editUrl' => $isPreview ? route('admin.superblogs.articles.edit', [$superblog, $article]) : null,
            // The public address even in the preview, so the share links look as they will once live.
            'shareUrl' => PublicSite::articleUrl($superblog, $article->published_slug ?: $article->slug),
            'relatedArticles' => $this->related($superblog, $article, $isPreview),
        ]);
    }

    /** How many articles "Läs också" shows under an article. */
    public const RELATED = 3;

    /**
     * "Läs också" under an article (decided 15 December 2026): other articles the same page would list. Manual
     * articles come first, newest first; RSS articles fill the places left, from the same RSS feed first (the closest
     * thing to a topic until categories exist), then the newest. A published magazine and
     * its preview use the published version; the preview of an offline magazine the selected articles' saved version.
     *
     * @return list<array{id: int, title: string, url: string, is_manual: bool, image_url: ?string, image_alt: string, published_at: ?Carbon}>
     */
    public function related(Superblog $superblog, Article $article, bool $isPreview): array
    {
        $published = $superblog->status === 'published' || ! $isPreview;
        // rssItem too: applying the snapshot reads it, which would otherwise be one query per related article.
        $query = $superblog->articles()->getQuery()->whereKeyNot($article->getKey())->with(['image', 'rssItem']);
        $published
            ? $query->where('status', 'published')->whereNotNull('published_at')->whereNotNull('published_snapshot')
            : $query->where('is_selected_for_publication', true);

        $query->orderByRaw("case when source_type = 'manual' then 0 else 1 end");

        $feedId = $article->rssItem?->rss_source_id;
        if ($feedId !== null) {
            $query->orderByRaw(
                'case when rss_item_id in (select id from rss_items where rss_source_id = ?) then 0 else 1 end',
                [$feedId],
            );
        }

        return $query->orderByDesc('published_at')->orderByDesc('id')->limit(self::RELATED)->get()
            ->map(function (Article $related) use ($superblog, $isPreview, $published): array {
                $related = $published ? app(ArticlePublicationSnapshot::class)->apply($related) : $related;

                return [
                    'id' => (int) $related->getKey(),
                    'title' => $related->title,
                    'url' => self::url($superblog, $related, $isPreview),
                    'is_manual' => $related->source_type === 'manual',
                    'image_url' => match (true) {
                        ! $related->image => null,
                        $isPreview => route('admin.superblogs.articles.image', [$superblog, $related]),
                        default => PublicSite::imageUrl($superblog, $related->published_slug),
                    },
                    'image_alt' => (string) $related->image?->alt_text,
                    'published_at' => $related->published_at,
                ];
            })->all();
    }

    /**
     * The article's introduction as plain text, for front-page cards: the first paragraph, found the same way as
     * the article page's description, but without its 160-character limit.
     * It reads the article exactly as passed. The front page of a published magazine has already applied the
     * published snapshot to its articles, so the live page and the preview get the published introduction, never
     * a later draft. A document that cannot be read gives an empty string instead of breaking the front page.
     */
    public function introduction(Article $article): string
    {
        if ($article->content_format === ArticleContentFormat::BlocksV1) {
            try {
                $document = $this->documents->readFrom($article);
            } catch (ValidationException) {
                return '';
            }

            return $document === null ? '' : $this->renderer->introductionText($document);
        }

        return $this->htmlSanitizer->firstParagraphText($this->htmlSanitizer->sanitize((string) $article->content));
    }

    /**
     * The same view data as an article page, for a page (Om oss, Kontakt, Integritetspolicy) shown in its own view.
     *
     * @param  array<string, mixed>  $snapshot
     */
    public function content(Superblog $superblog, Article $article, array $snapshot, bool $isPreview): array
    {
        $imageUrl = match (true) {
            ! $article->image => null,
            $isPreview => route('admin.superblogs.articles.image', [$superblog, $article]),
            default => PublicSite::imageUrl($superblog, $article->published_slug),
        };

        return $this->articleViewData($superblog, $article, $snapshot, $imageUrl);
    }

    /** @param  array<string, mixed>  $snapshot */
    private function articleViewData(Superblog $superblog, Article $article, array $snapshot, ?string $imageUrl): array
    {
        $links = [];

        foreach ($article->articleLinks as $link) {
            if ($link->type !== 'brand'
                || ! $this->isHttpUrl($link->url)
                || isset($links['brand'])) {
                continue;
            }

            $links['brand'] = [
                'url' => $link->url,
                'anchor_text' => $link->anchor_text,
            ];
        }

        $rssItem = $article->rssItem;
        $sources = array_values(array_map(
            fn (array $source): array => $this->sourceDetails($source, $rssItem),
            array_filter(
                $snapshot['sources'] ?? [],
                fn (array $source): bool => $this->isHttpUrl((string) ($source['url'] ?? '')),
            ),
        ));

        $image = $article->image ? [
            'src' => $imageUrl,
            'alt' => (string) $article->image->alt_text,
            'ai_generated' => (bool) $article->image->ai_generated,
            'credit_html' => PhotoCredit::html($article->image),
        ] : null;

        if ($article->content_format === ArticleContentFormat::BlocksV1) {
            try {
                $document = $this->documents->readFrom($article);
            } catch (ValidationException) {
                abort(404);
            }

            // An image block whose image is not this article's is left out, not a reason to hide the whole page.
            $document['blocks'] = array_values(array_filter(
                $document['blocks'],
                fn (array $block): bool => $block['type'] !== 'image'
                    || ($article->image && (int) $block['media_id'] === (int) $article->image->getKey()),
            ));

            $bodyHtml = $this->renderer->render($document, $article->image, $imageUrl, $article->articleLinks);
            $descriptionText = $this->renderer->introductionText($document);
            $imageInBody = collect($document['blocks'])->contains(fn (array $block): bool => $block['type'] === 'image');
        } else {
            // Sanitize legacy records again at the output boundary before the view renders HTML.
            $safeContent = $this->htmlSanitizer->sanitize($article->content);
            $bodyHtml = $this->renderer->qualifySponsoredLinks($safeContent, $article->articleLinks);
            $descriptionText = $this->htmlSanitizer->firstParagraphText($safeContent);
            $imageInBody = false;
        }

        return [
            'title' => $article->title,
            'slug' => $article->slug,
            // The search-engine title and description, or else the title and the introduction.
            'meta_title' => $article->meta_title ?: $article->title,
            'description' => $article->meta_description ?: Str::limit($descriptionText, 160, '…', preserveWords: true),
            // Feed authors are not shown: every article without its own byline is the magazine's (decided 9 December 2026).
            'author' => $article->author_name ?: $superblog->editorialByline(),
            'created_at' => $article->created_at,
            'published_at' => $article->published_at,
            'content_modified_at' => $article->content_modified_at,
            'source_type' => $article->source_type,
            'is_ai_processed' => $article->source_type === 'rss',
            'image' => $image,
            'image_in_body' => $imageInBody,
            'body_html' => $bodyHtml,
            'links' => $links,
            'sources' => $sources,
        ];
    }

    /**
     * A source as shown in Källor and in the JSON-LD: the original headline and address frozen in the published
     * snapshot, plus who published it (the feed's name) and when. Those two come from the RSS item, which is never
     * changed, so reading them here keeps every existing snapshot as it is. When the item or its feed is gone, the
     * site's host name stands in for the name and the date is left out.
     *
     * @param  array{name?: string, url: string}  $source
     * @return array{name: string, url: string, publisher: string, published_at: ?Carbon}
     */
    private function sourceDetails(array $source, ?RssItem $rssItem): array
    {
        $fromItem = $rssItem !== null && $rssItem->url === $source['url'];
        $host = preg_replace('/^www\./', '', (string) parse_url($source['url'], PHP_URL_HOST));

        return [
            'name' => (string) ($source['name'] ?? '') ?: $host,
            'url' => $source['url'],
            'publisher' => trim((string) ($fromItem ? $rssItem->rssSource?->name : '')) ?: $host,
            'published_at' => $fromItem ? $rssItem->published_at : null,
        ];
    }

    private function isHttpUrl(string $url): bool
    {
        return in_array(strtolower((string) parse_url($url, PHP_URL_SCHEME)), ['http', 'https'], true);
    }

    /** Where an article card links: the preview stays inside the authorized preview, public pages use the magazine's domain. */
    public static function url(Superblog $superblog, Article $article, bool $isPreview): string
    {
        return $isPreview
            ? route('admin.superblogs.preview.article', [$superblog, $article])
            : PublicSite::articleUrl($superblog, $article->published_slug ?: $article->slug);
    }
}
