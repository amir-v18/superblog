<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Superblog;
use App\Support\MagazinePages;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\Gate;

/** Opens Om oss, Kontakt or Integritetspolicy in the article editor, like any article. */
class MagazinePageController extends Controller
{
    /**
     * The page's article is made from the default text the first time; after that this only redirects. That makes
     * the GET idempotent: the unique (superblog_id, page) index keeps it to one row however often it is opened.
     */
    public function edit(Superblog $superblog, string $page): RedirectResponse
    {
        Gate::authorize('manageArticles', $superblog);

        return to_route('admin.superblogs.articles.edit', [$superblog, MagazinePages::articleForEditing($superblog, $page)]);
    }
}
