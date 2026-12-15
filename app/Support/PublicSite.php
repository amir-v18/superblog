<?php

namespace App\Support;

use App\Models\Superblog;
use Illuminate\Http\Exceptions\HttpResponseException;

/**
 * Magazines are served on their own domain; the central host (config app.central_host) serves only the admin.
 * This class finds the magazine for a request host and builds links that stay on the magazine's domain.
 */
class PublicSite
{
    /** Route-name prefix of the local-only /superblogs/{domain} routes (APP_ENV=local, where real domains do not resolve). */
    private const LOCAL_ROUTE_PREFIX = 'local.superblogs.';

    /**
     * The magazine whose saved domain is exactly this host. When only the www or non-www twin of a published
     * magazine's domain matches, the request is redirected there (301) with the same path and query.
     * The magazine's publication status is checked by the controllers, so drafts still give 404.
     */
    public static function resolve(string $host): Superblog
    {
        $host = strtolower($host);
        abort_if($host === '' || $host === self::centralHost(), 404);

        $superblog = Superblog::query()->where('domain', $host)->first();
        if ($superblog !== null) {
            return $superblog;
        }

        $twin = str_starts_with($host, 'www.') ? substr($host, 4) : 'www.'.$host;
        $redirectTo = Superblog::query()->where('domain', $twin)->where('status', 'published')->exists();
        if ($redirectTo) {
            $request = request();

            throw new HttpResponseException(redirect()->away($request->getScheme().'://'.$twin.$request->getRequestUri(), 301));
        }

        abort(404);
    }

    /** The magazine behind a local /superblogs/{domain} URL: its saved domain, with or without www. */
    public static function forLocalDomain(string $domain): Superblog
    {
        $domain = strtolower($domain);

        return Superblog::query()->whereIn('domain', [$domain, 'www.'.$domain])->orderBy('id')->firstOrFail();
    }

    public static function centralHost(): string
    {
        return (string) config('app.central_host');
    }

    /** True for a domain staff may not give a magazine: the central host or its www/non-www twin. */
    public static function isCentralHost(string $domain): bool
    {
        $strip = fn (string $host): string => str_starts_with($host, 'www.') ? substr($host, 4) : $host;

        return $strip(strtolower($domain)) === $strip(self::centralHost());
    }

    public static function homeUrl(Superblog $superblog): string
    {
        return self::onLocalSlugRoute()
            ? route(self::LOCAL_ROUTE_PREFIX.'show', self::localDomain($superblog))
            : route('public.superblogs.show', $superblog);
    }

    public static function articleUrl(Superblog $superblog, string $slug): string
    {
        return self::onLocalSlugRoute()
            ? route(self::LOCAL_ROUTE_PREFIX.'articles.show', [self::localDomain($superblog), $slug])
            : route('public.superblogs.articles.show', [$superblog, $slug]);
    }

    public static function imageUrl(Superblog $superblog, string $slug): string
    {
        return self::onLocalSlugRoute()
            ? route(self::LOCAL_ROUTE_PREFIX.'articles.image', [self::localDomain($superblog), $slug])
            : route('public.superblogs.articles.image', [$superblog, $slug]);
    }

    /** One of the fixed pages in App\Support\MagazinePages, e.g. /om-oss. */
    public static function pageUrl(Superblog $superblog, string $slug): string
    {
        return self::onLocalSlugRoute()
            ? route(self::LOCAL_ROUTE_PREFIX.'pages.show', [self::localDomain($superblog), $slug])
            : route('public.superblogs.pages.show', [$superblog, $slug]);
    }

    /** The reader search page (the builder's preview has its own, see ArticleSearch::url()). */
    public static function searchUrl(Superblog $superblog): string
    {
        return self::onLocalSlugRoute()
            ? route(self::LOCAL_ROUTE_PREFIX.'search', self::localDomain($superblog))
            : route('public.superblogs.search', $superblog);
    }

    public static function sitemapUrl(Superblog $superblog): string
    {
        return self::onLocalSlugRoute()
            ? route(self::LOCAL_ROUTE_PREFIX.'sitemap', self::localDomain($superblog))
            : route('public.superblogs.sitemap', $superblog);
    }

    /** The {localSite} segment of the local routes: the saved domain without a leading www. */
    private static function localDomain(Superblog $superblog): string
    {
        return preg_replace('/^www\./', '', (string) $superblog->domain);
    }

    /** Links on a page opened through the local /superblogs/{domain} routes stay on those routes instead of a domain that does not resolve locally. */
    private static function onLocalSlugRoute(): bool
    {
        $request = request();

        // A 404 for a URL no route matched (the magazine's 404 page) has no route; locally the path tells.
        if ($request->route() === null) {
            return app()->environment('local')
                && strtolower($request->getHost()) === strtolower(self::centralHost())
                && str_starts_with($request->path(), 'superblogs/');
        }

        return str_starts_with((string) $request->route()->getName(), self::LOCAL_ROUTE_PREFIX);
    }
}
