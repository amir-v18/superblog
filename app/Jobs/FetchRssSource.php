<?php

namespace App\Jobs;

use App\Models\RssSource;
use App\Services\ArticleRewriteDispatcher;
use App\Services\RssFeedFetcher;
use App\Support\RssFeedFetchException;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;

/** One scheduled fetch of one source, queued by rss:fetch-due so a slow feed never delays the others. */
class FetchRssSource implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    /** A failed feed is retried at the next interval, not immediately; the warning already tells staff. */
    public int $tries = 1;

    public int $timeout = 60;

    public bool $deleteWhenMissingModels = true;

    public function __construct(public RssSource $rssSource) {}

    public function handle(RssFeedFetcher $fetcher, ArticleRewriteDispatcher $rewriteDispatcher): void
    {
        $source = $this->rssSource->fresh();
        if (! $source || ! $source->is_active) {
            return;
        }

        try {
            $fetcher->fetchScheduled($source, $rewriteDispatcher);
        } catch (RssFeedFetchException) {
            // Recorded as an rss_fetch_failed warning by the fetcher.
        }
    }
}
