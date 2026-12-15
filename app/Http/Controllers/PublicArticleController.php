<?php

namespace App\Http\Controllers;

use App\Models\Article;
use App\Models\Superblog;
use App\Support\ArticlePage;
use App\Support\ArticlePublicationSnapshot;
use Illuminate\View\View;

class PublicArticleController extends Controller
{
    public function show(
        Superblog $superblog,
        Article $article,
        ArticlePage $page,
        ArticlePublicationSnapshot $snapshots,
    ): View {
        abort_unless($superblog->status === 'published', 404);

        $article = $superblog->articles()
            ->whereKey($article->getKey())
            ->where('status', 'published')
            ->whereNotNull('published_at')
            ->whereNotNull('published_snapshot')
            ->with(['articleLinks', 'rssItem', 'image'])
            ->firstOrFail();

        $snapshot = $article->published_snapshot;

        return $page->view($superblog, $snapshots->apply($article), $snapshot, isPreview: false);
    }
}
