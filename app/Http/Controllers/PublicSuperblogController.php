<?php

namespace App\Http\Controllers;

use App\Models\Superblog;
use App\Support\ArticleSearch;
use App\Support\FrontPageCache;
use App\Support\MagazinePages;
use App\Support\SuperblogHomeContent;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

class PublicSuperblogController extends Controller
{
    public function __invoke(Request $request, Superblog $superblog, SuperblogHomeContent $homeContent, FrontPageCache $cache): Response
    {
        abort_unless($superblog->status === 'published', 404);

        // The same site as the builder's preview, so the published page looks like what was previewed. The rendered
        // HTML is cached until the magazine's content changes (App\Support\FrontPageCache).
        return $cache->respond($superblog, $request, fn () => view($homeContent->siteFor($superblog).'.home', [
            'superblog' => $superblog,
            ...$homeContent->for($superblog),
            'isPreview' => false,
            'pageLinks' => MagazinePages::links($superblog, isPreview: false),
            'searchUrl' => ArticleSearch::url($superblog, isPreview: false),
        ]));
    }
}
