<?php

namespace App\Console\Commands;

use App\Jobs\FetchRssSource;
use App\Models\AppSetting;
use App\Models\RssSource;
use Illuminate\Console\Command;

/** Runs every minute from the scheduler and queues a fetch for each active source whose interval has passed. */
class FetchDueRssSources extends Command
{
    protected $signature = 'rss:fetch-due';

    protected $description = 'Queue scheduled fetches for active RSS sources that are due';

    public function handle(): int
    {
        $interval = AppSetting::rssFetchInterval();
        if ($interval === null) {
            $this->components->info('Schemalagd hämtning är avstängd.');

            return self::SUCCESS;
        }

        // A source is due one interval after its last scheduled attempt, whether that attempt succeeded or not.
        // The attempt time is claimed before queueing, so a slow queue never queues the same source twice.
        $dueBefore = now()->subMinutes($interval);
        $queued = 0;

        RssSource::query()
            ->where('is_active', true)
            ->where(fn ($query) => $query->whereNull('last_scheduled_fetch_at')->orWhere('last_scheduled_fetch_at', '<=', $dueBefore))
            ->orderBy('id')
            ->each(function (RssSource $source) use ($dueBefore, &$queued): void {
                $claimed = RssSource::query()
                    ->whereKey($source->getKey())
                    ->where(fn ($query) => $query->whereNull('last_scheduled_fetch_at')->orWhere('last_scheduled_fetch_at', '<=', $dueBefore))
                    ->update(['last_scheduled_fetch_at' => now()]);

                if ($claimed === 1) {
                    FetchRssSource::dispatch($source);
                    $queued++;
                }
            });

        $this->components->info("{$queued} flöden köades för hämtning.");

        return self::SUCCESS;
    }
}
