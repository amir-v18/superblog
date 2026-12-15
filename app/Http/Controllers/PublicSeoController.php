<?php

namespace App\Http\Controllers;

use App\Models\Superblog;
use App\Support\MagazinePages;
use App\Support\PublicSite;
use Illuminate\Http\Response;

/**
 * robots.txt and sitemap.xml for each magazine domain, plus a robots.txt for the central admin host that keeps
 * crawlers out. Drafts give 404 like their pages do. Only the live (published snapshot) articles are listed.
 */
class PublicSeoController extends Controller
{
    /** The sitemap protocol allows at most 50,000 URLs per file; the homepage takes one. */
    private const SITEMAP_ARTICLE_LIMIT = 49_999;

    public function robots(Superblog $superblog): Response
    {
        abort_unless($superblog->status === 'published', 404);

        return $this->text("User-agent: *\nDisallow:\n\nSitemap: ".PublicSite::sitemapUrl($superblog)."\n");
    }

    public function centralRobots(): Response
    {
        return $this->text("User-agent: *\nDisallow: /\n");
    }

    public function sitemap(Superblog $superblog): Response
    {
        abort_unless($superblog->status === 'published', 404);

        $articles = $superblog->articles()
            ->where('status', 'published')
            ->whereNotNull('published_at')
            ->whereNotNull('published_snapshot')
            ->orderByDesc('published_at')
            ->limit(self::SITEMAP_ARTICLE_LIMIT)
            ->get(['id', 'published_slug', 'published_at', 'content_modified_at']);

        $urls = $articles->map(fn ($article): array => [
            'loc' => PublicSite::articleUrl($superblog, $article->published_slug),
            'lastmod' => ($article->content_modified_at ?? $article->published_at)->toAtomString(),
        ]);

        $homeLastmod = $articles->map(fn ($article) => $article->content_modified_at ?? $article->published_at)->max();
        $urls->prepend(['loc' => PublicSite::homeUrl($superblog), 'lastmod' => $homeLastmod?->toAtomString()]);
        foreach (array_keys(MagazinePages::PAGES) as $slug) {
            $urls->push(['loc' => PublicSite::pageUrl($superblog, $slug), 'lastmod' => null]);
        }

        return response()
            ->view('seo.sitemap', ['urls' => $urls])
            ->header('Content-Type', 'application/xml; charset=UTF-8');
    }

    private function text(string $body): Response
    {
        return response($body)->header('Content-Type', 'text/plain; charset=UTF-8');
    }
}
