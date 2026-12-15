<?php

namespace App\Support;

use App\Models\Article;
use App\Models\Superblog;
use Closure;
use Illuminate\Contracts\View\View;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Vite;
use Illuminate\Support\Str;
use Throwable;

/**
 * Caches the rendered HTML of a published magazine's public front page (Redis in production, any cache store works).
 *
 * Each magazine has a version value; every change to what the front page shows (articles, the magazine, images,
 * feeds) replaces it, so all its cached pages are skipped at once. Pages also expire after TTL as a safety net, and
 * the key includes the day (Classic and Rutor print today's date) and the Vite build (asset file names change on
 * every build). Only the public page is cached, never the admin preview.
 *
 * The cache is an optimisation only: if it fails, the page is rendered without it and saves still succeed
 * (CACHE_STORE=failover also falls back to the database when Redis is down).
 */
class FrontPageCache
{
    public const TTL_SECONDS = 600;

    /** @param  Closure(): View  $view */
    public function respond(Superblog $superblog, Request $request, Closure $view): Response
    {
        if (Vite::isRunningHot()) {
            return response($view());
        }

        // Only ?sida matters; other query strings (utm_… and the like) share the page. Like Laravel's paginator, a
        // missing or invalid value is page 1.
        $page = max(1, (int) filter_var($request->query('sida'), FILTER_VALIDATE_INT));

        try {
            $key = $this->key($superblog, $request, $page);
            $html = Cache::get($key);
        } catch (Throwable $exception) {
            report($exception);

            return response($view());
        }

        if (is_string($html)) {
            return response($html);
        }

        // A miss renders the view once and keeps it as the response's original, as an uncached page would.
        $response = response($view());

        try {
            Cache::put($key, $response->getContent(), self::TTL_SECONDS);
        } catch (Throwable $exception) {
            report($exception);
        }

        return $response;
    }

    private function key(Superblog $superblog, Request $request, int $page): string
    {
        return implode(':', [
            'front-page',
            $superblog->getKey(),
            $this->version($superblog->getKey()),
            now('Europe/Stockholm')->toDateString(),
            Vite::manifestHash() ?? 'no-build',
            sha1($request->getSchemeAndHttpHost().$request->getPathInfo()),
            $page,
        ]);
    }

    public static function forget(?int $superblogId): void
    {
        if (! $superblogId) {
            return;
        }

        // After the transaction commits: bumped earlier, a request in between would render the old, still visible
        // data and store it under the new version for TTL. Runs at once outside a transaction. A cache failure never fails the save that triggered it.
        DB::afterCommit(function () use ($superblogId): void {
            try {
                Cache::forever(self::versionKey($superblogId), Str::random(12));
            } catch (Throwable $exception) {
                report($exception);
            }
        });
    }

    public static function forgetForArticle(?int $articleId): void
    {
        if ($articleId) {
            // Fixed pages hide behind a global scope; their magazine is cleared too.
            self::forget(Article::withoutGlobalScopes()->whereKey($articleId)->value('superblog_id'));
        }
    }

    private function version(int $superblogId): string
    {
        return (string) Cache::get(self::versionKey($superblogId), '0');
    }

    private static function versionKey(int $superblogId): string
    {
        return "front-page-version:{$superblogId}";
    }
}
