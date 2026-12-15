<?php

namespace App\Http\Controllers;

use App\Models\Superblog;
use App\Support\ArticleSearch;
use Illuminate\Http\Request;
use Illuminate\View\View;

class PublicSearchController extends Controller
{
    /** The magazine's search page, /sok?q=…, inside the template's own article layout. */
    public function show(Request $request, Superblog $superblog, ArticleSearch $search): View
    {
        abort_unless($superblog->status === 'published', 404);

        return $search->view($superblog, $request->query('q'), isPreview: false);
    }
}
