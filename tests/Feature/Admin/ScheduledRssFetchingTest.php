<?php

namespace Tests\Feature\Admin;

use App\Jobs\FetchRssSource;
use App\Jobs\RewriteRssArticle;
use App\Models\AppSetting;
use App\Models\RssSource;
use App\Models\Superblog;
use App\Services\ArticleRewriteDispatcher;
use App\Services\RssFeedFetcher;
use App\Support\RssFeedDnsResolver;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Tests\Concerns\CreatesSuperblogs;
use Tests\TestCase;

class ScheduledRssFetchingTest extends TestCase
{
    use CreatesSuperblogs, RefreshDatabase;

    private string $feedBody = '';

    protected function setUp(): void
    {
        parent::setUp();
        Queue::fake();
        $this->mock(RssFeedDnsResolver::class)->shouldReceive('resolve')->andReturn(['93.184.216.34']);
        // One fake that serves whatever feedWith() last set; a second Http::fake() would not replace the first.
        Http::fake(fn () => Http::response($this->feedBody, 200));
    }

    public function test_scheduled_fetch_imports_the_newest_items_up_to_the_daily_cap_and_skips_the_rest(): void
    {
        // 23:30 in Stockholm; the cap day changes at Swedish midnight, not UTC midnight.
        $this->travelTo(Carbon::parse('2026-12-07 22:30:00', 'UTC'));
        $source = $this->source(dailyLimit: 2);
        $this->feedWith([1, 2, 3, 4]);

        $this->assertSame(['imported' => 2, 'skipped' => 2], $this->runScheduled($source));
        $this->assertSame(['Story 4', 'Story 3'], $this->titlesWithArticles($source), 'Newest first, regardless of feed order.');
        $this->assertSame(['Story 1', 'Story 2'], $source->rssItems()->whereNotNull('skipped_at')->orderBy('title')->pluck('title')->all());
        Queue::assertPushed(RewriteRssArticle::class, 2);

        // Same day: nothing left of the cap, and existing items (skipped or not) are left alone.
        $this->feedWith([1, 2, 3, 4, 5]);
        $this->assertSame(['imported' => 0, 'skipped' => 1], $this->runScheduled($source));

        // After Swedish midnight the cap resets, but skipped items never come back as a backlog.
        $this->travelTo(Carbon::parse('2026-12-07 23:30:00', 'UTC'));
        $this->feedWith([1, 2, 3, 4, 5, 6]);
        $this->assertSame(['imported' => 1, 'skipped' => 0], $this->runScheduled($source));
        $this->assertSame(['Story 6', 'Story 4', 'Story 3'], $this->titlesWithArticles($source));
        $this->assertSame(3, $source->rssItems()->whereNotNull('skipped_at')->count());
        Queue::assertPushed(RewriteRssArticle::class, 3);
    }

    public function test_manual_fetch_is_separate_from_the_cap_and_never_imports_skipped_items(): void
    {
        $admin = $this->makeUser(approved: true, superAdmin: true);
        $source = $this->source(dailyLimit: 1, owner: $admin);
        $this->feedWith([1, 2]);
        $this->runScheduled($source); // Story 2 imported, Story 1 skipped.

        $this->feedWith([1, 2, 3, 4]);
        $this->actingAs($admin)->post(route('admin.superblogs.rss-sources.fetch', [$source->superblog_id, $source]), ['quantity' => 5])
            ->assertSessionHas('status', 'Hämtningen är klar. 2 nya artiklar lades till i Innehåll.');
        $this->assertSame(['Story 4', 'Story 3', 'Story 2'], $this->titlesWithArticles($source));
        $this->assertSame('manual', $source->rssItems()->where('title', 'Story 4')->value('fetched_via'));

        // Manual imports did not use today's cap, which Story 2 already filled.
        $this->assertSame(1, RssFeedFetcher::scheduledImportsToday($source));
        $this->feedWith([1, 2, 3, 4, 5]);
        $this->assertSame(['imported' => 0, 'skipped' => 1], $this->runScheduled($source->fresh()));
    }

    public function test_due_sources_are_queued_only_when_scheduling_is_on_and_their_interval_has_passed(): void
    {
        $this->travelTo(Carbon::parse('2026-12-07 10:00:00'));
        $active = $this->source();
        $paused = $this->source(active: false, superblog: $active->superblog);

        $this->artisan('rss:fetch-due')->assertSuccessful();
        Queue::assertNotPushed(FetchRssSource::class);

        AppSetting::setRssFetchInterval(60);
        $this->artisan('rss:fetch-due')->assertSuccessful();
        Queue::assertPushed(FetchRssSource::class, fn (FetchRssSource $job): bool => $job->rssSource->is($active));
        Queue::assertPushed(FetchRssSource::class, 1);
        $this->assertNull($paused->fresh()->last_scheduled_fetch_at);

        $this->travel(59)->minutes();
        $this->artisan('rss:fetch-due');
        Queue::assertPushed(FetchRssSource::class, 1);

        $this->travel(1)->minutes();
        $this->artisan('rss:fetch-due');
        Queue::assertPushed(FetchRssSource::class, 2);
    }

    public function test_only_admins_change_the_interval(): void
    {
        $admin = $this->makeUser(approved: true, superAdmin: true);
        $editor = $this->makeUser(approved: true);

        $this->actingAs($editor)->get(route('admin.settings.edit'))->assertForbidden();
        $this->put(route('admin.settings.update'), ['rss_interval' => '60'])->assertForbidden();

        $this->actingAs($admin)->get(route('admin.settings.edit'))->assertOk()->assertSee('Automatisk hämtning av RSS-flöden');
        $this->put(route('admin.settings.update'), ['rss_interval' => '60'])->assertRedirect(route('admin.settings.edit'));
        $this->assertSame(60, AppSetting::rssFetchInterval());

        $this->put(route('admin.settings.update'), ['rss_interval' => 'custom', 'rss_interval_custom' => '10'])
            ->assertSessionHasErrors('rss_interval_custom');
        $this->put(route('admin.settings.update'), ['rss_interval' => 'custom', 'rss_interval_custom' => '90']);
        $this->assertSame(90, AppSetting::rssFetchInterval());

        $this->put(route('admin.settings.update'), ['rss_interval' => 'off']);
        $this->assertNull(AppSetting::rssFetchInterval());
    }

    public function test_the_daily_cap_is_saved_and_the_on_off_switch_keeps_it(): void
    {
        $admin = $this->makeUser(approved: true, superAdmin: true);
        $source = $this->source(owner: $admin);
        $this->assertSame(5, $source->fresh()->daily_limit);

        $this->actingAs($admin)->put(route('admin.superblogs.rss-sources.update', [$source->superblog_id, $source]), [
            'name' => $source->name, 'url' => $source->url, 'is_active' => '1', 'daily_limit' => '12',
        ])->assertSessionHasNoErrors();
        $this->assertSame(12, $source->fresh()->daily_limit);

        $this->put(route('admin.superblogs.rss-sources.update', [$source->superblog_id, $source]), [
            'name' => $source->name, 'url' => $source->url, 'is_active' => '0',
        ])->assertSessionHasNoErrors();
        $this->assertSame(12, $source->fresh()->daily_limit);

        $this->put(route('admin.superblogs.rss-sources.update', [$source->superblog_id, $source]), [
            'name' => $source->name, 'url' => $source->url, 'is_active' => '1', 'daily_limit' => '0',
        ])->assertSessionHasErrors('daily_limit');
    }

    /** @return array{imported: int, skipped: int} */
    private function runScheduled(RssSource $source): array
    {
        return app(RssFeedFetcher::class)->fetchScheduled($source, app(ArticleRewriteDispatcher::class));
    }

    private function source(int $dailyLimit = 5, bool $active = true, ?Superblog $superblog = null, $owner = null): RssSource
    {
        $superblog ??= $this->makeSuperblog($owner ?? $this->makeUser(approved: true, superAdmin: true));

        return $superblog->rssSources()->create([
            'name' => 'Nyheter '.$superblog->rssSources()->count(),
            'url' => 'https://feeds.example.com/feed-'.$superblog->rssSources()->count().'.xml',
            'is_active' => $active,
            'daily_limit' => $dailyLimit,
        ]);
    }

    /** @param list<int> $numbers  items in feed order (oldest first); a higher number is a newer item */
    private function feedWith(array $numbers): void
    {
        $items = array_map(fn (int $number): string => '<item><guid>story-'.$number.'</guid><title>Story '.$number.'</title>'
            .'<link>https://news.example/story-'.$number.'</link>'
            .'<pubDate>'.Carbon::parse('2026-12-01 08:00:00')->addHours($number)->toRfc2822String().'</pubDate>'
            .'<description>Summary '.$number.'</description></item>', $numbers);

        $this->feedBody = '<?xml version="1.0"?><rss version="2.0"><channel><title>Feed</title>'.implode('', $items).'</channel></rss>';
    }

    /** @return list<string> */
    private function titlesWithArticles(RssSource $source): array
    {
        return $source->rssItems()->whereHas('article')->orderByDesc('published_at')->pluck('title')->all();
    }
}
