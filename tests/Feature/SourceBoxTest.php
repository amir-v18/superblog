<?php

namespace Tests\Feature;

use App\Models\Article;
use App\Models\Superblog;
use App\Support\ArticlePublicationSnapshot;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\CreatesPublishedArticleSnapshots;
use Tests\Concerns\CreatesSuperblogs;
use Tests\TestCase;

/** Källor: who published each source and when, links that open in a new tab, and the sources in the JSON-LD. */
class SourceBoxTest extends TestCase
{
    use CreatesPublishedArticleSnapshots, CreatesSuperblogs, RefreshDatabase;

    public function test_a_source_names_its_feed_links_its_headline_in_a_new_tab_and_gives_its_date(): void
    {
        [$superblog, $article] = $this->rssArticle();

        $html = $this->get(route('public.superblogs.articles.show', [$superblog, $article->published_slug]))->assertOk()->getContent();
        $box = substr($html, strpos($html, '<aside aria-labelledby="sources-heading"'));

        $this->assertStringContainsString('<span class="font-semibold">Skogsnytt:</span>', $box);
        $this->assertMatchesRegularExpression('#<a href="https://news.example.test/original-story" target="_blank" rel="noopener"[^>]*>Originalrubrik<span class="sr-only"> \(öppnas i en ny flik\)</span></a>#', $box);
        $this->assertStringContainsString('<time datetime="2026-12-03T07:30:00+00:00">3 december 2026</time>', $box);
    }

    public function test_the_sources_are_in_the_json_ld_as_what_the_article_is_based_on(): void
    {
        [$superblog, $article] = $this->rssArticle();

        $html = $this->get(route('public.superblogs.articles.show', [$superblog, $article->published_slug]))->assertOk()->getContent();
        preg_match('#<script type="application/ld\+json">(.*?)</script>#s', $html, $match);
        $jsonLd = json_decode($match[1], true);

        $this->assertSame([[
            '@type' => 'NewsArticle',
            'headline' => 'Originalrubrik',
            'url' => 'https://news.example.test/original-story',
            'publisher' => ['@type' => 'Organization', 'name' => 'Skogsnytt'],
            'datePublished' => '2026-12-03T07:30:00+00:00',
        ]], $jsonLd['isBasedOn']);
    }

    public function test_a_manual_article_has_no_sources_in_the_json_ld(): void
    {
        $admin = $this->makeUser(approved: true, superAdmin: true);
        $superblog = $this->makeSuperblog($admin);
        $superblog->update(['status' => 'published', 'domain' => 'tidningen.test']);
        $article = $this->snapshotPublishedArticle($superblog->articles()->create([
            'title' => 'Manuell', 'slug' => 'manuell', 'content' => '<p>Text.</p>', 'source_type' => 'manual',
            'status' => 'published', 'is_selected_for_publication' => true, 'published_at' => now()->subHour(),
        ]));

        $this->get(route('public.superblogs.articles.show', [$superblog, $article->published_slug]))
            ->assertOk()
            ->assertDontSee('isBasedOn');
    }

    public function test_without_its_rss_item_a_source_falls_back_to_the_host_and_no_date(): void
    {
        [$superblog, $article] = $this->rssArticle();
        $article->rssItem->delete();

        $html = $this->get(route('public.superblogs.articles.show', [$superblog, $article->published_slug]))->assertOk()->getContent();

        $this->assertStringContainsString('<span class="font-semibold">news.example.test:</span>', $html);
        $this->assertStringContainsString('>Originalrubrik<span class="sr-only">', $html);
        $this->assertStringNotContainsString('<time datetime="2026-12-03', $html);
    }

    public function test_already_published_articles_get_no_unpublished_changes(): void
    {
        [, $article] = $this->rssArticle();

        // Name and date are read from the RSS item, so the frozen snapshot stays the same shape.
        $this->assertFalse(app(ArticlePublicationSnapshot::class)->hasWorkingChanges($article->fresh()));
        $this->assertSame([['name' => 'Originalrubrik', 'url' => 'https://news.example.test/original-story']], $article->fresh()->published_snapshot['sources']);
    }

    /** @return array{Superblog, Article} */
    private function rssArticle(): array
    {
        $admin = $this->makeUser(approved: true, superAdmin: true);
        $superblog = $this->makeSuperblog($admin);
        $superblog->update(['status' => 'published', 'domain' => 'tidningen.test']);
        $source = $superblog->rssSources()->create(['name' => 'Skogsnytt', 'url' => 'https://feeds.example.test/rss.xml', 'is_active' => true]);
        $item = $source->rssItems()->create([
            'title' => 'Originalrubrik',
            'url' => 'https://news.example.test/original-story',
            'published_at' => '2026-12-03 07:30:00',
            'content' => 'Originaltext.',
        ]);
        $article = $superblog->articles()->create([
            'rss_item_id' => $item->getKey(),
            'title' => 'Omskriven rubrik',
            'slug' => 'omskriven-rubrik',
            'content' => '<p>Första stycket.</p>',
            'source_type' => 'rss',
            'status' => 'published',
            'is_selected_for_publication' => true,
            'published_at' => now()->subHour(),
        ]);

        return [$superblog, $this->snapshotPublishedArticle($article)];
    }
}
