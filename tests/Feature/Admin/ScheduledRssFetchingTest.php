<?php

namespace Tests\Feature\Admin;

use App\Jobs\FetchRssSource;
use App\Jobs\RewriteRssArticle;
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

    public function test_manual_fetch_is_separate_from_the_cap_and_also_takes_skipped_items_newest_first(): void
    {
        $admin = $this->makeUser(approved: true, superAdmin: true);
        $source = $this->source(dailyLimit: 1, owner: $admin);
        $this->feedWith([1, 2]);
        $this->runScheduled($source); // Story 2 imported, Story 1 skipped.

        // Hämta nu takes the newest first: the new Story 4 and 3, then the skipped Story 1 up to the quantity.
        $this->feedWith([1, 2, 3, 4]);
        $fetch = fn (int $quantity) => $this->actingAs($admin)->post(route('admin.superblogs.rss-sources.fetch', [$source->superblog_id, $source]), ['quantity' => $quantity]);
        $fetch(2)->assertSessionHas('status', 'Hämtningen är klar. 2 nya artiklar lades till i Innehåll.');
        $this->assertSame(['Story 4', 'Story 3', 'Story 2'], $this->titlesWithArticles($source));
        $fetch(5)->assertSessionHas('status', 'Hämtningen är klar. 1 ny artikel lades till i Innehåll.');
        $this->assertSame(['Story 4', 'Story 3', 'Story 2', 'Story 1'], $this->titlesWithArticles($source));
        $this->assertNull($source->rssItems()->where('title', 'Story 1')->value('skipped_at'));
        $this->assertSame('manual', $source->rssItems()->where('title', 'Story 1')->value('fetched_via'));
        $this->assertSame('manual', $source->rssItems()->where('title', 'Story 4')->value('fetched_via'));
        $fetch(5)->assertSessionHas('status', 'Hämtningen är klar. Inga nya artiklar: alla poster i flödet har redan blivit artiklar.');

        // Manual imports did not use today's cap, which Story 2 already filled.
        $this->assertSame(1, RssFeedFetcher::scheduledImportsToday($source->superblog));
        $this->feedWith([1, 2, 3, 4, 5]);
        $this->assertSame(['imported' => 0, 'skipped' => 1], $this->runScheduled($source->fresh()));
    }

    public function test_a_raised_cap_takes_posts_skipped_earlier_the_same_day_but_never_older_ones(): void
    {
        $this->travelTo(Carbon::parse('2026-12-09 10:00:00', 'UTC'));
        $source = $this->source(dailyLimit: 1);
        $this->feedWith([1, 2, 3]);
        $this->assertSame(['imported' => 1, 'skipped' => 2], $this->runScheduled($source)); // Story 3 in, 2 and 1 skipped.

        // The admin raises today's cap to 2: one more, the newest skipped post.
        $source->superblog->update(['rss_daily_limit' => 2]);
        $this->assertSame(['imported' => 1, 'skipped' => 0], $this->runScheduled($source->fresh()));
        $this->assertSame(['Story 3', 'Story 2'], $this->titlesWithArticles($source));
        $this->assertNull($source->rssItems()->where('title', 'Story 2')->value('skipped_at'));
        $this->assertSame(2, RssFeedFetcher::scheduledImportsToday($source->superblog), 'It counts toward today\'s cap.');
        $this->assertSame(['imported' => 0, 'skipped' => 0], $this->runScheduled($source->fresh()), 'The cap is full again.');

        // The next day Story 1, skipped yesterday, stays skipped; only new posts come in.
        $this->travelTo(Carbon::parse('2026-12-10 10:00:00', 'UTC'));
        $this->feedWith([1, 2, 3, 4]);
        $this->assertSame(['imported' => 1, 'skipped' => 0], $this->runScheduled($source->fresh()));
        $this->assertSame(['Story 4', 'Story 3', 'Story 2'], $this->titlesWithArticles($source));
        $this->assertNotNull($source->rssItems()->where('title', 'Story 1')->value('skipped_at'));
    }

    public function test_the_daily_cap_is_shared_by_all_feeds_of_one_magazine(): void
    {
        $first = $this->source(dailyLimit: 3);
        $second = $this->source(superblog: $first->superblog);
        $other = $this->source(dailyLimit: 3);
        $this->feedWith([1, 2]);

        $this->assertSame(['imported' => 2, 'skipped' => 0], $this->runScheduled($first));
        $this->assertSame(['imported' => 1, 'skipped' => 1], $this->runScheduled($second), 'One left of the magazine\'s three.');
        $this->assertSame(['imported' => 2, 'skipped' => 0], $this->runScheduled($other), 'Another magazine has its own cap.');
    }

    public function test_due_sources_are_queued_only_when_their_magazine_schedules_them_and_its_interval_has_passed(): void
    {
        $this->travelTo(Carbon::parse('2026-12-07 10:00:00'));
        $active = $this->source();
        $paused = $this->source(active: false, superblog: $active->superblog);
        $unscheduled = $this->source();

        $this->artisan('rss:fetch-due')->assertSuccessful();
        Queue::assertNotPushed(FetchRssSource::class);

        $active->superblog->update(['rss_fetch_interval_minutes' => 60]);
        $this->artisan('rss:fetch-due')->assertSuccessful();
        Queue::assertPushed(FetchRssSource::class, fn (FetchRssSource $job): bool => $job->rssSource->is($active));
        Queue::assertPushed(FetchRssSource::class, 1);
        $this->assertNull($paused->fresh()->last_scheduled_fetch_at);
        $this->assertNull($unscheduled->fresh()->last_scheduled_fetch_at, 'Its magazine has scheduled fetching off.');

        $this->travel(59)->minutes();
        $this->artisan('rss:fetch-due');
        Queue::assertPushed(FetchRssSource::class, 1);

        $this->travel(1)->minutes();
        $this->artisan('rss:fetch-due');
        Queue::assertPushed(FetchRssSource::class, 2);
    }

    public function test_only_admins_change_a_magazines_automation_in_floden(): void
    {
        $admin = $this->makeUser(approved: true, superAdmin: true);
        $superblog = $this->makeSuperblog($admin);
        $editor = $this->makeUser(approved: true);
        $superblog->staff()->attach($editor->getKey());
        $url = route('admin.superblogs.automation.update', $superblog);

        $this->assertNull($superblog->rss_fetch_interval_minutes, 'A magazine made outside the builder form has scheduled fetching off…');
        $this->assertSame(5, $superblog->rss_daily_limit, '…five articles a day…');
        $this->assertTrue($superblog->auto_publish_rss, '…and automatic publishing on.');

        $this->actingAs($editor)->put($url, ['rss_interval' => '60', 'rss_daily_limit' => '5'])->assertForbidden();

        $this->actingAs($admin)->get(route('admin.superblogs.edit', [$superblog, 'flik' => 'floden']))->assertOk()
            ->assertSee('Automatik')->assertSee('Max nya artiklar per dygn')->assertSee('Publicera RSS-artiklar automatiskt')
            ->assertSee('name="auto_publish_rss" value="1" role="switch" checked', false);
        $this->put($url, ['rss_interval' => '60', 'rss_daily_limit' => '12', 'auto_publish_rss' => '0'])
            ->assertRedirect(route('admin.superblogs.edit', [$superblog, 'flik' => 'floden']))
            ->assertSessionHas('status', 'Inställningarna har sparats. Aktiva flöden hämtas inom en minut och sedan varje timme.');
        $superblog->refresh();
        $this->assertSame([60, 12, false], [$superblog->rss_fetch_interval_minutes, $superblog->rss_daily_limit, $superblog->auto_publish_rss]);

        // A new interval or cap makes the feeds due right away; only the publishing switch does not.
        $source = $superblog->rssSources()->create(['name' => 'Nyheter', 'url' => 'https://feeds.example.com/a.xml', 'is_active' => true, 'last_scheduled_fetch_at' => now()]);
        $this->put($url, ['rss_interval' => '60', 'rss_daily_limit' => '12', 'auto_publish_rss' => '1'])
            ->assertSessionHas('status', 'Inställningarna har sparats. Aktiva flöden hämtas varje timme.');
        $this->assertNotNull($source->fresh()->last_scheduled_fetch_at);
        $this->put($url, ['rss_interval' => '60', 'rss_daily_limit' => '20', 'auto_publish_rss' => '1']);
        $this->assertNull($source->fresh()->last_scheduled_fetch_at);
        $this->artisan('rss:fetch-due');
        Queue::assertPushed(FetchRssSource::class, fn (FetchRssSource $job): bool => $job->rssSource->is($source));

        $this->put($url, ['rss_interval' => 'custom', 'rss_interval_custom' => '10', 'rss_daily_limit' => '0'])
            ->assertSessionHasErrors(['rss_interval_custom', 'rss_daily_limit']);
        $this->put($url, ['rss_interval' => 'custom', 'rss_interval_custom' => '90', 'rss_daily_limit' => '12', 'auto_publish_rss' => '1']);
        $this->assertSame(90, $superblog->fresh()->rss_fetch_interval_minutes);
        $this->assertTrue($superblog->fresh()->auto_publish_rss);

        $this->put($url, ['rss_interval' => 'off', 'rss_daily_limit' => '12']);
        $this->assertNull($superblog->fresh()->rss_fetch_interval_minutes);

        // The global page is gone.
        $this->get('/admin/installningar')->assertNotFound();
    }

    /** @return array{imported: int, skipped: int} */
    private function runScheduled(RssSource $source): array
    {
        return app(RssFeedFetcher::class)->fetchScheduled($source, app(ArticleRewriteDispatcher::class));
    }

    /** A new source in a new magazine, or in $superblog; $dailyLimit sets that magazine's daily cap. */
    private function source(?int $dailyLimit = null, bool $active = true, ?Superblog $superblog = null, $owner = null): RssSource
    {
        $superblog ??= $this->newSuperblog($owner ?? $this->makeUser(approved: true, superAdmin: true));
        if ($dailyLimit !== null) {
            $superblog->update(['rss_daily_limit' => $dailyLimit]);
        }

        return $superblog->rssSources()->create([
            'name' => 'Nyheter '.$superblog->rssSources()->count(),
            'url' => 'https://feeds.example.com/feed-'.$superblog->rssSources()->count().'.xml',
            'is_active' => $active,
        ]);
    }

    /** makeSuperblog() reuses one name per test, so further magazines get their own. */
    private function newSuperblog($owner): Superblog
    {
        $first = Superblog::query()->first();

        return $first
            ? $owner->superblogs()->create(['template_id' => $first->template_id, 'name' => 'Magasin '.Superblog::query()->count()])
            : $this->makeSuperblog($owner);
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
