<?php

namespace Tests\Feature\Admin;

use App\Models\RssSource;
use App\Models\Superblog;
use App\Models\Warning;
use App\Services\ArticleRewriteDispatcher;
use App\Services\RssFeedFetcher;
use App\Support\RssFeedDnsResolver;
use App\Support\RssFeedFetchException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Tests\Concerns\CreatesSuperblogs;
use Tests\TestCase;

/** User-Agent, conditional fetching, pausing after failures, the feed test and the 30-minute default. */
class RssHardeningTest extends TestCase
{
    use CreatesSuperblogs, RefreshDatabase;

    private const FEED = '<?xml version="1.0"?><rss version="2.0"><channel><title>Feed</title>'
        .'<item><guid>a</guid><title>A</title><link>https://news.example/a</link></item>'
        .'<item><guid>b</guid><title>B</title><link>https://news.example/b</link></item></channel></rss>';

    protected function setUp(): void
    {
        parent::setUp();
        Queue::fake();
        $this->mock(RssFeedDnsResolver::class)->shouldReceive('resolve')->andReturn(['93.184.216.34']);
    }

    public function test_a_scheduled_fetch_identifies_itself_and_sends_the_feeds_validators_back(): void
    {
        Http::fake(fn (Request $request) => $request->hasHeader('If-None-Match', '"v1"')
            ? Http::response('', 304)
            : Http::response(self::FEED, 200, ['ETag' => '"v1"', 'Last-Modified' => 'Mon, 14 Dec 2026 08:00:00 GMT']));
        $source = $this->source();

        $this->assertSame(['imported' => 2, 'skipped' => 0], $this->scheduled($source));
        $source->refresh();
        $this->assertSame(['"v1"', 'Mon, 14 Dec 2026 08:00:00 GMT'], [$source->etag, $source->last_modified]);

        // Unchanged: the feed answers 304 and nothing is read or imported.
        $this->assertSame(['imported' => 0, 'skipped' => 0], $this->scheduled($source));

        Http::assertSent(fn (Request $request): bool => $request->header('User-Agent') === [RssFeedFetcher::userAgent()]
            && str_starts_with(RssFeedFetcher::userAgent(), 'SuperblogRSS/1.0 (+'));
        Http::assertSent(fn (Request $request): bool => $request->header('If-Modified-Since') === ['Mon, 14 Dec 2026 08:00:00 GMT']);
    }

    public function test_a_scheduled_fetch_reads_the_whole_feed_again_once_a_day(): void
    {
        // A server that always answers 304 to a conditional request, even when the feed has changed.
        Http::fake(fn (Request $request) => $request->hasHeader('If-None-Match')
            ? Http::response('', 304)
            : Http::response(self::FEED, 200, ['ETag' => '"stuck"']));
        $source = $this->source();
        $this->scheduled($source);
        $source->rssItems()->each(fn ($item) => $item->article()->delete());
        $source->rssItems()->delete();

        $this->travel(23)->hours();
        $this->assertSame(0, $this->scheduled($source)['imported'], 'Within a day the 304 is trusted.');

        $this->travel(2)->hours();
        $this->assertSame(2, $this->scheduled($source)['imported'], 'A day after the last full read it reads the whole feed.');
        $this->assertTrue($source->fresh()->last_full_fetch_at->isToday());
    }

    public function test_deleting_items_forgets_the_validators_so_the_next_fetch_reads_the_whole_feed(): void
    {
        Http::fake(['*' => Http::response(self::FEED, 200, ['ETag' => '"v1"', 'Last-Modified' => 'Mon, 14 Dec 2026 08:00:00 GMT'])]);
        $source = $this->source();
        $this->scheduled($source);
        $superblog = $source->superblog;
        $this->actingAs($this->admin);

        $this->delete(route('admin.superblogs.rss-sources.items.destroy', [$superblog, $source, $source->rssItems()->first()]))->assertRedirect();
        $this->assertSame([null, null], [$source->fresh()->etag, $source->fresh()->last_modified]);

        $this->scheduled($source);
        $this->assertNotNull($source->fresh()->etag);
        $this->delete(route('admin.superblogs.rss-sources.items.clear.destroy', [$superblog, $source]))->assertRedirect();
        $this->assertSame([null, null], [$source->fresh()->etag, $source->fresh()->last_modified]);
    }

    public function test_hamta_nu_always_reads_the_whole_feed(): void
    {
        Http::fake(['*' => Http::response(self::FEED, 200, ['ETag' => '"v1"'])]);
        $source = $this->source();
        $source->forceFill(['etag' => '"v1"'])->save();

        app(RssFeedFetcher::class)->fetch($source, app(ArticleRewriteDispatcher::class), 1);

        Http::assertSent(fn (Request $request): bool => ! $request->hasHeader('If-None-Match'));
    }

    public function test_five_failures_in_a_row_pause_the_feed_and_turning_it_on_starts_over(): void
    {
        Http::fake(['*' => Http::response('', 500)]);
        $source = $this->source();

        foreach (range(1, 4) as $attempt) {
            $this->failScheduled($source);
        }
        $this->assertTrue($source->fresh()->is_active);
        $this->assertSame(4, $source->fresh()->consecutive_failures);

        $this->failScheduled($source);
        $source->refresh();
        $this->assertFalse($source->is_active);
        $this->assertTrue($source->isPausedAfterFailures());
        $this->assertStringStartsWith('Flödet har pausats efter 5 misslyckade hämtningar i rad.', Warning::query()->sole()->message);

        $this->actingAs($this->admin)
            ->get(route('admin.superblogs.edit', [$source->superblog, 'flik' => 'floden']))
            ->assertSee('Pausad efter 5 misslyckade hämtningar i rad');

        // The switch in Flöden resends the saved address, so it is not test-fetched again.
        $this->put(route('admin.superblogs.rss-sources.update', [$source->superblog, $source]), [
            'fran' => 'byggaren', 'name' => $source->name, 'url' => $source->url, 'is_active' => '1',
        ])->assertRedirect();
        $source->refresh();
        $this->assertSame([true, 0, null], [$source->is_active, $source->consecutive_failures, $source->paused_at]);
        Http::assertSentCount(5);
    }

    public function test_a_success_ends_the_run_of_failures(): void
    {
        $source = $this->source();
        $source->forceFill(['consecutive_failures' => 3])->save();
        Http::fake(['*' => Http::response(self::FEED)]);

        $this->scheduled($source);

        $this->assertSame(0, $source->fresh()->consecutive_failures);
    }

    public function test_a_new_feed_or_address_is_test_fetched_and_refused_when_it_does_not_work(): void
    {
        Http::fake([
            'feeds.example.com/broken.xml' => Http::response('<html>Not a feed</html>'),
            '*' => Http::response(self::FEED),
        ]);
        $superblog = $this->makeSuperblog($this->admin());
        $this->actingAs($this->admin);

        $this->post(route('admin.superblogs.rss-sources.store', $superblog), ['name' => 'Trasig', 'url' => 'https://feeds.example.com/broken.xml', 'is_active' => '1'])
            ->assertSessionHasErrors(['url' => 'Adressen svarar inte med ett RSS- eller Atom-flöde. Kontrollera att du har angett flödets adress.']);
        $this->assertSame(0, $superblog->rssSources()->count());

        $this->post(route('admin.superblogs.rss-sources.store', $superblog), ['name' => 'Fungerar', 'url' => 'https://feeds.example.com/ok.xml', 'is_active' => '1'])
            ->assertSessionHas('status', 'Flödet har lagts till. Testhämtningen fungerade: 2 poster hittades.');
        $source = $superblog->rssSources()->sole();
        $this->assertSame(0, $source->rssItems()->count(), 'The test saves nothing.');

        // A new address on an existing feed is tested too, and starts over with no validators.
        $source->forceFill(['etag' => '"old"', 'consecutive_failures' => 2])->save();
        $this->put(route('admin.superblogs.rss-sources.update', [$superblog, $source]), ['name' => 'Fungerar', 'url' => 'https://feeds.example.com/broken.xml', 'is_active' => '1'])
            ->assertSessionHasErrors('url');
        $this->put(route('admin.superblogs.rss-sources.update', [$superblog, $source]), ['name' => 'Fungerar', 'url' => 'https://feeds.example.com/new.xml', 'is_active' => '1'])
            ->assertSessionHasNoErrors();
        $source->refresh();
        $this->assertSame(['https://feeds.example.com/new.xml', null, 0], [$source->url, $source->etag, $source->consecutive_failures]);
    }

    public function test_a_magazine_created_in_admin_fetches_every_30_minutes(): void
    {
        $existing = $this->makeSuperblog($this->admin());

        $this->actingAs($this->admin)->post(route('admin.superblogs.store'), [
            '_form' => 'create-superblog',
            'name' => 'Nytt magasin',
            'template_id' => $existing->template_id,
        ])->assertSessionHasNoErrors();

        $this->assertSame(30, Superblog::query()->where('name', 'Nytt magasin')->sole()->rss_fetch_interval_minutes);
        $this->assertNull($existing->fresh()->rss_fetch_interval_minutes, 'Existing magazines keep their setting.');
    }

    private $admin;

    private function admin()
    {
        return $this->admin ??= $this->makeUser(approved: true, superAdmin: true);
    }

    private function source(): RssSource
    {
        return $this->makeSuperblog($this->admin())->rssSources()->create([
            'name' => 'Nyheter', 'url' => 'https://feeds.example.com/feed.xml', 'is_active' => true,
        ]);
    }

    /** @return array{imported: int, skipped: int} */
    private function scheduled(RssSource $source): array
    {
        return app(RssFeedFetcher::class)->fetchScheduled($source->fresh(), app(ArticleRewriteDispatcher::class));
    }

    private function failScheduled(RssSource $source): void
    {
        try {
            $this->scheduled($source);
            $this->fail('The fetch should have failed.');
        } catch (RssFeedFetchException) {
        }
    }
}
