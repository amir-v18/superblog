<?php

namespace App\Http\Controllers;

use App\Models\Superblog;
use App\Support\MagazinePages;
use Illuminate\View\View;

class PublicPageController extends Controller
{
    /** Om oss, Kontakt or Integritetspolicy on a published magazine. */
    public function show(Superblog $superblog, string $page): View
    {
        abort_unless($superblog->status === 'published', 404);

        return MagazinePages::view($superblog, $page, isPreview: false);
    }
}
