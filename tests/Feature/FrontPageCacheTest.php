<?php

namespace Tests\Feature;

use App\Models\Article;
use App\Models\Superblog;
use App\Support\ArticlePublicationSnapshot;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Tests\Concerns\CreatesSuperblogs;
use Tests\TestCase;

/** The public front page is served from the cache until something it shows changes. */
class FrontPageCacheTest extends TestCase
{
    use CreatesSuperblogs, RefreshDatabase;

    public function test_the_front_page_is_cached_and_cleared_by_publishing_and_magazine_changes(): void
    {
        $superblog = $this->magazine();
        $first = $this->published($superblog, 'Första nyheten');
        $url = route('public.superblogs.show', $superblog);

        $this->get($url)->assertOk()->assertSee('Första nyheten');

        // A write that skips the model events proves the second request comes from the cache.
        DB::table('articles')->where('id', $first->getKey())->update(['title' => 'Ändrad bakom ryggen']);
        $this->get($url)->assertOk()->assertSee('Första nyheten');

        // Publishing a new article clears it.
        $this->published($superblog, 'Andra nyheten');
        $this->get($url)->assertOk()->assertSee('Andra nyheten');

        // So does a change to the magazine itself.
        $superblog->update(['name' => 'Nya Tidningen']);
        $this->get($url)->assertOk()->assertSee('Nya Tidningen');

        // Taking the magazine offline is never hidden by the cache.
        $superblog->update(['status' => 'draft']);
        $this->get($url)->assertNotFound();
    }

    public function test_pages_are_cached_separately_and_other_query_strings_share_a_page(): void
    {
        $superblog = $this->magazine();
        foreach (range(1, 10) as $i) {
            $this->published($superblog, "Nyhet nummer {$i}", now()->subHours($i));
        }
        $url = route('public.superblogs.show', $superblog);

        $this->get($url)->assertOk()->assertSee('Nyhet nummer 1');
        DB::table('articles')->delete();

        // Other query strings get the cached page 1; page 2 is its own entry, rendered fresh, so it is now past the end.
        $this->get($url.'?utm_source=nyhetsbrev')->assertOk()->assertSee('Nyhet nummer 1');
        $this->get($url.'?sida=2')->assertNotFound();
    }

    public function test_a_redis_outage_falls_back_to_the_database_and_never_blocks_publishing(): void
    {
        // Redis on a closed port: CACHE_STORE=failover must carry on with the database cache.
        config([
            'cache.default' => 'failover',
            'database.redis.cache.port' => 1,
            'database.redis.cache.max_retries' => 0,
            'database.redis.default.port' => 1,
            'database.redis.default.max_retries' => 0,
        ]);
        $superblog = $this->magazine();
        $url = route('public.superblogs.show', $superblog);

        $this->published($superblog, 'Första nyheten');
        $this->get($url)->assertOk()->assertSee('Första nyheten');
        $this->published($superblog, 'Andra nyheten');
        $this->get($url)->assertOk()->assertSee('Andra nyheten');
        // Search is rate limited through the cache too.
        $this->get(route('public.superblogs.search', [$superblog, 'q' => 'nyheten']))->assertOk()->assertSee('Andra nyheten');
    }

    public function test_emptying_a_feeds_items_clears_the_cache(): void
    {
        $superblog = $this->magazine();
        $feed = $superblog->rssSources()->create(['name' => 'Skogsnytt', 'url' => 'https://feeds.example.test/rss.xml', 'is_active' => true]);
        $feed->rssItems()->create(['title' => 'Original', 'url' => 'https://news.example.test/a', 'content' => 'Text.']);
        $url = route('public.superblogs.show', $superblog);
        $this->get($url)->assertOk();
        $before = Cache::get('front-page-version:'.$superblog->getKey());

        $this->actingAs($superblog->user)
            ->delete(route('admin.superblogs.rss-sources.items.clear.destroy', [$superblog, $feed]))
            ->assertRedirect();

        $this->assertNotSame($before, Cache::get('front-page-version:'.$superblog->getKey()));
    }

    private function magazine(): Superblog
    {
        $superblog = $this->makeSuperblog($this->makeUser(approved: true, superAdmin: true));
        $superblog->update(['name' => 'Tidningen', 'status' => 'published', 'domain' => 'tidningen.test']);

        return $superblog;
    }

    private function published(Superblog $superblog, string $title, $publishedAt = null): Article
    {
        $article = $superblog->articles()->create([
            'title' => $title, 'slug' => str($title)->slug(), 'content' => '<p>Text.</p>', 'source_type' => 'manual',
            'status' => 'draft', 'is_selected_for_publication' => true, 'published_at' => $publishedAt ?? now(),
        ]);
        app(ArticlePublicationSnapshot::class)->publish($article);

        return $article->fresh();
    }
}
