<?php

namespace App\Support;

use App\Models\Superblog;
use Illuminate\Http\Request;
use Illuminate\View\View;
use Throwable;

/**
 * The 404 page of a published magazine, in its own template and theme (decided 15 December 2026): the magazine's
 * header and footer, a short message, a link to the front page and the search form. Every other 404 (the central
 * host, unknown domains and unpublished magazines, which must look like they do not exist) keeps the plain error page.
 */
class MagazineNotFoundPage
{
    /** The page's HTML, or null when the plain error page should be shown instead. */
    public static function render(Request $request): ?string
    {
        try {
            $superblog = self::magazine($request);

            return $superblog ? self::view($superblog)->render() : null;
        } catch (Throwable $exception) {
            // An error page must never fail itself; the plain page is always a safe answer.
            report($exception);

            return null;
        }
    }

    /**
     * The published magazine behind the request: its saved domain, or locally the /superblogs/{domain} path on the
     * central host. A 404 for an unknown URL is rendered before any route matches, so the host decides.
     */
    public static function magazine(Request $request): ?Superblog
    {
        $host = strtolower($request->getHost());

        if ($host === strtolower(PublicSite::centralHost())) {
            if (! app()->environment('local') || ! preg_match('#^superblogs/([^/]+)#', $request->path(), $match)) {
                return null;
            }
            $domain = strtolower($match[1]);

            return Superblog::query()->whereIn('domain', [$domain, 'www.'.$domain])->where('status', 'published')->orderBy('id')->first();
        }

        return Superblog::query()->where('domain', $host)->where('status', 'published')->first();
    }

    private static function view(Superblog $superblog): View
    {
        $templates = config('templates.list', []);

        return view('templates.not-found', [
            'layout' => $templates[(string) $superblog->template?->seed_key]['page_layout']
                ?? $templates[config('templates.default')]['page_layout']
                ?? 'layouts.public',
            'theme' => Theme::forSuperblog($superblog),
            'superblog' => $superblog,
            'siteName' => $superblog->name,
            'homeUrl' => PublicSite::homeUrl($superblog),
            'searchUrl' => PublicSite::searchUrl($superblog),
            'isPreview' => false,
            'pageLinks' => MagazinePages::links($superblog, isPreview: false),
        ]);
    }
}
