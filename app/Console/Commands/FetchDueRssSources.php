<?php

namespace App\Console\Commands;

use App\Jobs\FetchRssSource;
use App\Models\RssSource;
use App\Models\Superblog;
use Illuminate\Console\Command;

/** Runs every minute from the scheduler and queues a fetch for each active source whose magazine's interval has passed. */
class FetchDueRssSources extends Command
{
    protected $signature = 'rss:fetch-due';

    protected $description = 'Queue scheduled fetches for active RSS sources that are due';

    public function handle(): int
    {
        // Each magazine has its own interval (null = scheduled fetching off). A source is due one interval after
        // its last scheduled attempt, whether that attempt succeeded or not. The attempt time is claimed before
        // queueing, so a slow queue never queues the same source twice.
        $queued = 0;

        Superblog::query()
            ->whereNotNull('rss_fetch_interval_minutes')
            ->orderBy('id')
            ->each(function (Superblog $superblog) use (&$queued): void {
                $dueBefore = now()->subMinutes($superblog->rss_fetch_interval_minutes);
                $due = fn ($query) => $query->whereNull('last_scheduled_fetch_at')->orWhere('last_scheduled_fetch_at', '<=', $dueBefore);

                $superblog->rssSources()
                    ->where('is_active', true)
                    ->where($due)
                    ->orderBy('id')
                    ->each(function (RssSource $source) use ($due, &$queued): void {
                        $claimed = RssSource::query()->whereKey($source->getKey())->where($due)->update(['last_scheduled_fetch_at' => now()]);

                        if ($claimed === 1) {
                            FetchRssSource::dispatch($source);
                            $queued++;
                        }
                    });
            });

        $this->components->info("{$queued} flöden köades för hämtning.");

        return self::SUCCESS;
    }
}
