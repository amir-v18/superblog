<?php

namespace Tests\Concerns;

use App\Models\Article;
use App\Support\ArticlePublicationSnapshot;

trait CreatesPublishedArticleSnapshots
{
    protected function snapshotPublishedArticle(Article $article): Article
    {
        $attributes = ['published_slug' => $article->slug];

        if ($article->status === 'published' && $article->is_selected_for_publication && $article->published_at !== null) {
            $attributes['published_snapshot'] = app(ArticlePublicationSnapshot::class)->capture($article);
        }

        $article->forceFill($attributes)->save();

        return $article->fresh();
    }
}
