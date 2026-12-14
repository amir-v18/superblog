<?php

namespace App\Support;

use App\Enums\ArticleContentFormat;
use App\Models\Article;
use App\Models\Superblog;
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
            'editUrl' => $isPreview ? route('admin.superblogs.articles.edit', [$superblog, $article]) : null,
        ]);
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
        $sources = array_values(array_filter(
            $snapshot['sources'] ?? [],
            fn (array $source): bool => $this->isHttpUrl((string) ($source['url'] ?? '')),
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
            'description' => Str::limit($descriptionText, 160, '…', preserveWords: true),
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
