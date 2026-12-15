<?php

namespace App\Support;

use App\Enums\ArticleContentFormat;
use App\Models\Article;
use App\Models\ArticleLink;
use App\Models\Media;
use App\Models\RssItem;
use Illuminate\Support\Facades\Storage;

/** Keeps editable Article fields separate from the exact version currently served publicly. */
class ArticlePublicationSnapshot
{
    /** @return array<string, mixed> */
    public function capture(Article $article): array
    {
        $article->loadMissing(['articleLinks', 'image', 'rssItem']);
        $rssItem = $article->rssItem;

        return [
            'version' => 1,
            'title' => $article->title,
            'meta_title' => $article->meta_title,
            'meta_description' => $article->meta_description,
            'author_name' => $article->author_name,
            'content' => $article->content,
            'content_format' => $article->content_format instanceof ArticleContentFormat
                ? $article->content_format->value
                : ($article->content_format ?? ArticleContentFormat::LegacyHtml->value),
            'source_type' => $article->source_type,
            'article_links' => $article->articleLinks->map(fn (ArticleLink $link): array => [
                'type' => $link->type,
                'url' => $link->url,
                'anchor_text' => $link->anchor_text,
            ])->values()->all(),
            'image' => $article->image ? [
                'id' => (int) $article->image->getKey(),
                'path' => $article->image->path,
                'filename' => $article->image->filename,
                'mime_type' => $article->image->mime_type,
                'alt_text' => $article->image->alt_text,
                'ai_generated' => (bool) $article->image->ai_generated,
                // Only for a royalty-free photo, so older snapshots and other images compare unchanged.
                ...($article->image->source_name ? $article->image->only(Media::CREDIT_FIELDS) : []),
            ] : null,
            'sources' => $rssItem ? [['name' => $rssItem->title, 'url' => $rssItem->url]] : [],
            'rss_author' => $rssItem?->author,
        ];
    }

    /** Apply the frozen public values to an in-memory Article for the existing Blade renderers. */
    public function apply(Article $article): Article
    {
        $snapshot = $article->published_snapshot;
        abort_unless(is_array($snapshot) && ($snapshot['version'] ?? null) === 1, 404);

        $article->forceFill([
            'title' => $snapshot['title'],
            // Versions published before 14 December 2026 have none and fall back to the title and introduction.
            'meta_title' => $snapshot['meta_title'] ?? null,
            'meta_description' => $snapshot['meta_description'] ?? null,
            'slug' => $article->published_slug,
            'author_name' => $snapshot['author_name'] ?? null,
            'content' => $snapshot['content'],
            'content_format' => $snapshot['content_format'],
            'source_type' => $snapshot['source_type'],
        ]);

        $links = collect($snapshot['article_links'] ?? [])->map(function (array $attributes): ArticleLink {
            return (new ArticleLink)->forceFill($attributes);
        });
        $article->setRelation('articleLinks', $links);

        $imageData = $snapshot['image'] ?? null;
        $image = null;
        if (is_array($imageData)) {
            $image = (new Media)->forceFill($imageData);
            $article->setRelation('image', $image);
            $article->setRelation('media', $image);
        } else {
            $article->setRelation('image', null);
            $article->setRelation('media', null);
        }

        $rssItem = $article->rssItem;
        if ($rssItem && array_key_exists('rss_author', $snapshot)) {
            $rssItem->author = $snapshot['rss_author'];
        } elseif (! $rssItem && array_key_exists('rss_author', $snapshot) && $snapshot['rss_author'] !== null) {
            $rssItem = (new RssItem)->forceFill(['author' => $snapshot['rss_author']]);
        }
        $article->setRelation('rssItem', $rssItem);

        return $article;
    }

    /** Publish the current working fields and return the old image path when it is now safe to clean up. */
    public function publish(Article $article): ?string
    {
        $previous = $article->published_snapshot;
        $current = $this->capture($article);
        $previousImagePath = is_array($previous) ? ($previous['image']['path'] ?? null) : null;
        $currentImagePath = $current['image']['path'] ?? null;
        $contentChanged = is_array($previous) && $this->contentSignature($previous) !== $this->contentSignature($current);

        $article->forceFill([
            'published_slug' => $article->slug,
            'published_snapshot' => $current,
            'status' => 'published',
            'published_at' => $article->published_at ?? now(),
            'is_selected_for_publication' => true,
        ]);

        if ($contentChanged) {
            $article->content_modified_at = now();
        }

        $article->save();

        return $previousImagePath && $previousImagePath !== $currentImagePath ? $previousImagePath : null;
    }

    public function hasWorkingChanges(Article $article): bool
    {
        if (! is_array($article->published_snapshot)) {
            return true;
        }

        if ($article->published_slug !== $article->slug) {
            return true;
        }

        return $this->comparable($article->published_snapshot) !== $this->comparable($this->capture($article));
    }

    /** Delete an old file only after no Article row or frozen published version references it. */
    public function deleteOldImageFile(int $articleId, ?string $path): void
    {
        if (! $path || Media::query()->where('path', $path)->exists()) {
            return;
        }

        $snapshot = Article::query()->whereKey($articleId)->value('published_snapshot');
        $snapshot = is_string($snapshot) ? json_decode($snapshot, true) : $snapshot;
        if (is_array($snapshot) && ($snapshot['image']['path'] ?? null) === $path) {
            return;
        }

        Storage::disk('article_media')->delete($path);
    }

    /** @param array<string, mixed> $snapshot */
    private function contentSignature(array $snapshot): string
    {
        return json_encode([
            'title' => $snapshot['title'] ?? null,
            'content' => $snapshot['content'] ?? null,
            'content_format' => $snapshot['content_format'] ?? null,
            'article_links' => $snapshot['article_links'] ?? [],
            'image' => $snapshot['image'] ?? null,
        ], JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR);
    }

    /** @param array<string, mixed> $snapshot */
    private function comparable(array $snapshot): string
    {
        return json_encode([
            'title' => $snapshot['title'] ?? null,
            // A changed search-engine text is an unpublished change, but not a reader-facing content change.
            'meta_title' => $snapshot['meta_title'] ?? null,
            'meta_description' => $snapshot['meta_description'] ?? null,
            'author_name' => $snapshot['author_name'] ?? null,
            'content' => $snapshot['content'] ?? null,
            'content_format' => $snapshot['content_format'] ?? null,
            'source_type' => $snapshot['source_type'] ?? null,
            'article_links' => $snapshot['article_links'] ?? [],
            'image' => $snapshot['image'] ?? null,
            'sources' => $snapshot['sources'] ?? [],
            'rss_author' => $snapshot['rss_author'] ?? null,
        ], JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR);
    }
}
