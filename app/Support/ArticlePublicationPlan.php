<?php

namespace App\Support;

use App\Models\Article;
use App\Models\Superblog;
use Illuminate\Database\Eloquent\Collection;

/** Derives pending publication work from the saved selection, status, and current published snapshot. */
class ArticlePublicationPlan
{
    public function __construct(private readonly ArticlePublicationSnapshot $snapshots) {}

    /** @return array{selected:int,to_publish:Collection<int,Article>,to_update:Collection<int,Article>,to_withdraw:Collection<int,Article>,blocked:Collection<int,Article>,publish_superblog:bool,has_pending:bool} */
    public function for(Superblog $superblog, bool $canPublishSuperblog, bool $lock = false): array
    {
        $query = $superblog->articles()->with(['articleLinks', 'image', 'rssItem']);
        if ($lock) {
            $query->lockForUpdate();
        }
        $articles = $query->get();

        $toPublish = $articles->filter(fn (Article $article): bool => $article->is_selected_for_publication && $article->status === 'draft' && $this->isReady($article)
        )->values();
        $blocked = $articles->filter(fn (Article $article): bool => $article->is_selected_for_publication && $article->status === 'draft' && ! $this->isReady($article)
        )->values();
        $toUpdate = $articles->filter(fn (Article $article): bool => $article->is_selected_for_publication && $article->status === 'published' && $this->snapshots->hasWorkingChanges($article)
        )->values();
        $toWithdraw = $articles->filter(fn (Article $article): bool => ! $article->is_selected_for_publication && $article->status === 'published'
        )->values();
        $publishSuperblog = $canPublishSuperblog && $superblog->status !== 'published';

        return [
            'selected' => $articles->where('is_selected_for_publication', true)->count(),
            'to_publish' => $toPublish,
            'to_update' => $toUpdate,
            'to_withdraw' => $toWithdraw,
            'blocked' => $blocked,
            'publish_superblog' => $publishSuperblog,
            'has_pending' => $toPublish->isNotEmpty() || $toUpdate->isNotEmpty() || $toWithdraw->isNotEmpty() || $publishSuperblog,
        ];
    }

    private function isReady(Article $article): bool
    {
        return $article->source_type !== 'rss' || in_array($article->ai_status, ['not_required', 'ready'], true);
    }
}
