<?php

namespace App\Services;

use App\Models\Article;
use App\Support\ArticlePublicationCheck;
use App\Support\ArticlePublicationSnapshot;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Publishes an RSS article on its own when its magazine has "Publicera RSS-artiklar automatiskt" on (the default,
 * decided 9 December 2026): once the AI rewrite is ready and the article has its image, through the same checks
 * as a manual publish. An article that fails a check, has no image or whose image failed stays a draft for an
 * editor. Manual articles are never published automatically.
 */
class RssAutoPublisher
{
    public function __construct(
        private readonly ArticlePublicationCheck $check,
        private readonly ArticlePublicationSnapshot $snapshots,
    ) {}

    public function publishIfReady(int $articleId): bool
    {
        return DB::transaction(function () use ($articleId): bool {
            $article = Article::query()->with('superblog')->lockForUpdate()->find($articleId);

            if (! $article
                || ! $article->superblog?->auto_publish_rss
                || $article->source_type !== 'rss'
                || $article->status !== 'draft'
                || ! $article->is_selected_for_publication
                || $article->ai_status !== 'ready'
                || $article->ai_image_status !== null
                || ! $article->image()->exists()) {
                return false;
            }

            try {
                $this->check->ensure($article);
            } catch (ValidationException) {
                return false;
            }

            // A draft has no earlier published image, so there is no old file to clean up.
            $this->snapshots->publish($article);

            return true;
        });
    }
}
