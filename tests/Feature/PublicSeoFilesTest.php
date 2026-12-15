<?php

namespace Tests\Feature;

use App\Support\PublicSite;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Tests\Concerns\CreatesPublishedArticleSnapshots;
use Tests\Concerns\CreatesSuperblogs;
use Tests\TestCase;

/** Each magazine domain has its own robots.txt and sitemap.xml; the admin host tells crawlers to stay out. */
class PublicSeoFilesTest extends TestCase
{
    use CreatesPublishedArticleSnapshots, CreatesSuperblogs, RefreshDatabase;

    public function test_a_published_magazine_has_robots_txt_pointing_to_its_sitemap(): void
    {
        $this->publishedMagazine();

        $this->get('https://dagensbudbarare.se/robots.txt')
            ->assertOk()
            ->assertHeader('Content-Type', 'text/plain; charset=UTF-8')
            ->assertSeeText("User-agent: *\nDisallow:\n\nSitemap: https://dagensbudbarare.se/sitemap.xml", false);
    }

    public function test_the_sitemap_lists_the_homepage_and_only_live_articles(): void
    {
        $superblog = $this->publishedMagazine();
        $live = $this->snapshotPublishedArticle($superblog->articles()->create([
            'title' => 'Live artikel', 'slug' => 'live-artikel', 'content' => '<p>Text.</p>', 'source_type' => 'manual',
            'status' => 'published', 'is_selected_for_publication' => true, 'published_at' => Carbon::parse('2026-12-01 10:00:00'),
        ]));
        $live->forceFill(['content_modified_at' => Carbon::parse('2026-12-05 08:30:00')])->save();
        $superblog->articles()->create([
            'title' => 'Utkast', 'slug' => 'utkast', 'content' => '<p>Text.</p>', 'source_type' => 'manual', 'status' => 'draft',
        ]);

        $response = $this->get('https://dagensbudbarare.se/sitemap.xml')
            ->assertOk()
            ->assertHeader('Content-Type', 'application/xml; charset=UTF-8');

        $xml = simplexml_load_string($response->getContent());
        $this->assertNotFalse($xml);
        $locs = array_map('strval', $xml->xpath('//*[local-name()="loc"]'));
        // The home page, the live articles, then Om oss, Kontakt and Integritetspolicy.
        $this->assertSame([
            'https://dagensbudbarare.se',
            'https://dagensbudbarare.se/articles/live-artikel',
            'https://dagensbudbarare.se/om-oss',
            'https://dagensbudbarare.se/kontakt',
            'https://dagensbudbarare.se/integritetspolicy',
        ], $locs);
        $response->assertSee('<lastmod>'.Carbon::parse('2026-12-05 08:30:00')->toAtomString().'</lastmod>', false);
    }

    public function test_drafts_have_no_robots_or_sitemap(): void
    {
        $this->publishedMagazine()->update(['status' => 'draft']);

        $this->get('https://dagensbudbarare.se/robots.txt')->assertNotFound();
        $this->get('https://dagensbudbarare.se/sitemap.xml')->assertNotFound();
    }

    public function test_the_admin_host_disallows_all_crawling(): void
    {
        $this->get('http://'.PublicSite::centralHost().'/robots.txt')
            ->assertOk()
            ->assertSeeText("User-agent: *\nDisallow: /", false);
    }

    private function publishedMagazine()
    {
        $superblog = $this->makeSuperblog($this->makeUser(approved: true, superAdmin: true));
        $superblog->update(['status' => 'published', 'domain' => 'dagensbudbarare.se']);

        return $superblog;
    }
}
