<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Article;
use App\Models\Superblog;
use App\Support\ArticlePage;
use App\Support\ArticlePublicationSnapshot;
use App\Support\ArticleSearch;
use App\Support\MagazinePages;
use App\Support\SuperblogHomeContent;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Gate;

class SuperblogPreviewController extends Controller
{
    /**
     * The builder's live preview, shown in an iframe. Same access as the builder itself.
     */
    public function __invoke(Superblog $superblog, SuperblogHomeContent $homeContent): Response
    {
        Gate::authorize('view', $superblog);

        // The header also covers non-HTML crawlers; the meta tag in the template is a second line of defence.
        return response()
            ->view($homeContent->siteFor($superblog).'.home', [
                'superblog' => $superblog,
                ...$homeContent->for($superblog),
                'isPreview' => true,
                'pageLinks' => MagazinePages::links($superblog, isPreview: true),
                'searchUrl' => ArticleSearch::url($superblog, isPreview: true),
            ])
            ->header('X-Robots-Tag', 'noindex, nofollow');
    }

    /**
     * An article opened from the preview homepage. It follows the same rules as that homepage: a published
     * Superblog shows the live snapshot, an offline one shows the working version of a selected article.
     */
    public function article(Superblog $superblog, Article $article, ArticlePage $page, ArticlePublicationSnapshot $snapshots): Response
    {
        Gate::authorize('view', $superblog);

        $query = $superblog->articles()->whereKey($article->getKey())->with(['articleLinks', 'rssItem', 'image']);

        if ($superblog->status === 'published') {
            $article = $query->where('status', 'published')
                ->whereNotNull('published_at')
                ->whereNotNull('published_snapshot')
                ->firstOrFail();
            $snapshot = $article->published_snapshot;
            $article = $snapshots->apply($article);
        } else {
            $article = $query->where('is_selected_for_publication', true)->firstOrFail();
            $snapshot = $snapshots->capture($article);
        }

        return response($page->view($superblog, $article, $snapshot, isPreview: true))
            ->header('X-Robots-Tag', 'noindex, nofollow');
    }

    /** Om oss, Kontakt or Integritetspolicy opened from the preview, published or not. */
    public function page(Superblog $superblog, string $page): Response
    {
        Gate::authorize('view', $superblog);

        return response(MagazinePages::view($superblog, $page, isPreview: true))
            ->header('X-Robots-Tag', 'noindex, nofollow');
    }

    /** Search from the preview: the published version of a published magazine, else the selected articles' saved version. */
    public function search(Request $request, Superblog $superblog, ArticleSearch $search): Response
    {
        Gate::authorize('view', $superblog);

        return response($search->view($superblog, $request->query('q'), isPreview: true))
            ->header('X-Robots-Tag', 'noindex, nofollow');
    }
}
