<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\SaveRssSourceRequest;
use App\Models\RssItem;
use App\Models\RssSource;
use App\Models\Superblog;
use App\Services\ArticleRewriteDispatcher;
use App\Services\RssFeedFetcher;
use App\Support\FrontPageCache;
use App\Support\RssFeedFetchException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

class RssSourceController extends Controller
{
    public function index(Superblog $superblog): View
    {
        Gate::authorize('view', $superblog);

        return view('admin.rss-sources.index', [
            'superblog' => $superblog,
            'rssSources' => $superblog->rssSources()->orderBy('name')->paginate(20),
        ]);
    }

    public function create(Superblog $superblog): View
    {
        Gate::authorize('update', $superblog);

        return view('admin.rss-sources.form', [
            'superblog' => $superblog,
            'rssSource' => new RssSource(['is_active' => true]),
        ]);
    }

    public function store(SaveRssSourceRequest $request, Superblog $superblog, RssFeedFetcher $fetcher): RedirectResponse
    {
        $validated = $request->validated();
        $found = $this->testFeed($fetcher, $validated['url']);

        DB::transaction(function () use ($superblog, $validated): void {
            $lockedSuperblog = Superblog::whereKey($superblog->getKey())->lockForUpdate()->firstOrFail();
            $this->ensureUrlIsUnique($lockedSuperblog, $validated['url']);
            $lockedSuperblog->rssSources()->create($validated);
        });

        return $this->redirectAfterAction($request, $superblog)
            ->with('status', 'Flödet har lagts till. Testhämtningen fungerade: '.$this->describeItems($found).'.');
    }

    public function edit(Superblog $superblog, RssSource $rssSource): View
    {
        Gate::authorize('update', $superblog);
        $rssSource = $this->sourceForSuperblog($superblog, $rssSource);

        return view('admin.rss-sources.form', compact('superblog', 'rssSource'));
    }

    public function update(SaveRssSourceRequest $request, Superblog $superblog, RssSource $rssSource, RssFeedFetcher $fetcher): RedirectResponse
    {
        $validated = $request->validated();
        $rssSource = $this->sourceForSuperblog($superblog, $rssSource);
        // Only a new address is tested; switching a feed on or off or renaming it does not download anything.
        if ($validated['url'] !== $rssSource->url) {
            $this->testFeed($fetcher, $validated['url']);
        }

        DB::transaction(function () use ($superblog, $rssSource, $validated): void {
            $lockedSuperblog = Superblog::whereKey($superblog->getKey())->lockForUpdate()->firstOrFail();
            $lockedSource = $this->sourceForSuperblog($lockedSuperblog, $rssSource);
            $this->ensureUrlIsUnique($lockedSuperblog, $validated['url'], $lockedSource->getKey());
            $lockedSource->fill($validated);

            // A new address starts over: its own cache validators and no failures yet.
            if ($lockedSource->isDirty('url')) {
                $lockedSource->forceFill(['etag' => null, 'last_modified' => null, 'consecutive_failures' => 0]);
            }
            // Turning a feed on (also one paused after failures) gives it a fresh run; switching it off is staff's
            // own pause, not the fetcher's.
            if ($lockedSource->isDirty('is_active')) {
                $lockedSource->forceFill(['paused_at' => null, ...($lockedSource->is_active ? ['consecutive_failures' => 0] : [])]);
            }
            $lockedSource->save();
        });

        return $this->redirectAfterAction($request, $superblog)
            ->with('status', 'Flödet har sparats.');
    }

    public function confirmDeletion(Superblog $superblog, RssSource $rssSource): View
    {
        Gate::authorize('update', $superblog);
        $rssSource = $this->sourceForSuperblog($superblog, $rssSource);

        return view('admin.rss-sources.delete', compact('superblog', 'rssSource'));
    }

    public function destroy(Request $request, Superblog $superblog, RssSource $rssSource): RedirectResponse
    {
        Gate::authorize('update', $superblog);
        $this->sourceForSuperblog($superblog, $rssSource)->delete();

        return $this->redirectAfterAction($request, $superblog)
            ->with('status', 'Flödet har tagits bort. Dess RSS-poster togs bort; artiklar som skapats från dem finns kvar.');
    }

    public function fetch(Request $request, Superblog $superblog, RssSource $rssSource, RssFeedFetcher $fetcher, ArticleRewriteDispatcher $rewriteDispatcher): RedirectResponse
    {
        Gate::authorize('update', $superblog);
        $rssSource = $this->sourceForSuperblog($superblog, $rssSource);
        $quantity = (int) ($request->validate([
            'quantity' => ['sometimes', 'required', 'integer', 'min:1', 'max:500'],
        ])['quantity'] ?? 1);

        try {
            $imported = $fetcher->fetch($rssSource, $rewriteDispatcher, $quantity);
        } catch (RssFeedFetchException $exception) {
            return $this->redirectAfterAction($request, $superblog)
                ->with('error', $exception->getMessage());
        }

        // The layout renders status_link_* as a link after the status text, so the next step is one click away.
        return $this->redirectAfterAction($request, $superblog)
            ->with('status', match ($imported) {
                0 => 'Hämtningen är klar. Inga nya artiklar: alla poster i flödet har redan blivit artiklar.',
                1 => 'Hämtningen är klar. 1 ny artikel lades till i Innehåll.',
                default => "Hämtningen är klar. {$imported} nya artiklar lades till i Innehåll.",
            })
            ->with('status_link_url', route('admin.superblogs.edit', [$superblog, 'flik' => 'innehall']))
            ->with('status_link_label', 'Visa i Innehåll');
    }

    public function items(Superblog $superblog, RssSource $rssSource): View
    {
        Gate::authorize('view', $superblog);
        $rssSource = $this->sourceForSuperblog($superblog, $rssSource);

        return view('admin.rss-sources.items.index', [
            'superblog' => $superblog,
            'rssSource' => $rssSource,
            'rssItems' => $rssSource->rssItems()->with('article')->latest('published_at')->latest('id')->paginate(20),
        ]);
    }

    public function confirmItemDeletion(Superblog $superblog, RssSource $rssSource, RssItem $rssItem): View
    {
        Gate::authorize('update', $superblog);
        $rssSource = $this->sourceForSuperblog($superblog, $rssSource);
        $rssItem = $this->itemForSource($rssSource, $rssItem);

        return view('admin.rss-sources.items.delete', compact('superblog', 'rssSource', 'rssItem'));
    }

    public function destroyItem(Superblog $superblog, RssSource $rssSource, RssItem $rssItem): RedirectResponse
    {
        Gate::authorize('update', $superblog);
        $rssSource = $this->sourceForSuperblog($superblog, $rssSource);
        $this->itemForSource($rssSource, $rssItem)->delete();
        $this->forgetValidators($rssSource);

        return to_route('admin.superblogs.rss-sources.items.index', [$superblog, $rssSource])
            ->with('status', 'RSS-posten har tagits bort. En artikel som skapats från den finns kvar.');
    }

    public function confirmClearItems(Superblog $superblog, RssSource $rssSource): View
    {
        Gate::authorize('update', $superblog);
        $rssSource = $this->sourceForSuperblog($superblog, $rssSource);

        return view('admin.rss-sources.items.clear', compact('superblog', 'rssSource'));
    }

    public function clearItems(Superblog $superblog, RssSource $rssSource): RedirectResponse
    {
        Gate::authorize('update', $superblog);
        $rssSource = $this->sourceForSuperblog($superblog, $rssSource);
        $deleted = $rssSource->rssItems()->delete();
        $this->forgetValidators($rssSource);
        // One query for all items skips the model events, so the front page cache is cleared here.
        FrontPageCache::forget($superblog->getKey());

        return to_route('admin.superblogs.rss-sources.items.index', [$superblog, $rssSource])
            ->with('status', $deleted === 1
                ? '1 RSS-post togs bort. Artiklar som skapats från den finns kvar.'
                : "{$deleted} RSS-poster togs bort. Artiklar som skapats från dem finns kvar.");
    }

    /**
     * After items are deleted the next fetch must read the whole feed again, or a 304 would keep the deleted posts
     * from coming back.
     */
    private function forgetValidators(RssSource $rssSource): void
    {
        $rssSource->forceFill(['etag' => null, 'last_modified' => null])->save();
    }

    /** The feed test: a feed that cannot be fetched or read is refused in the form, with the fetch's own message. */
    private function testFeed(RssFeedFetcher $fetcher, string $url): int
    {
        try {
            return $fetcher->test($url);
        } catch (RssFeedFetchException $exception) {
            throw ValidationException::withMessages(['url' => $exception->getMessage()]);
        }
    }

    private function describeItems(int $count): string
    {
        return match ($count) {
            0 => 'flödet är tomt just nu',
            1 => '1 post hittades',
            default => "{$count} poster hittades",
        };
    }

    // Compares against a fixed value, so a request can never choose its own redirect target.
    private function redirectAfterAction(Request $request, Superblog $superblog): RedirectResponse
    {
        if ($request->input('fran') === 'byggaren') {
            return to_route('admin.superblogs.edit', [$superblog, 'flik' => 'floden']);
        }

        return to_route('admin.superblogs.rss-sources.index', $superblog);
    }

    private function sourceForSuperblog(Superblog $superblog, RssSource $rssSource): RssSource
    {
        return $superblog->rssSources()->whereKey($rssSource->getKey())->firstOrFail();
    }

    private function itemForSource(RssSource $rssSource, RssItem $rssItem): RssItem
    {
        return $rssSource->rssItems()->whereKey($rssItem->getKey())->firstOrFail();
    }

    private function ensureUrlIsUnique(Superblog $superblog, string $url, ?int $ignoreSourceId = null): void
    {
        $query = $superblog->rssSources()->where('url', $url);

        if ($ignoreSourceId !== null) {
            $query->whereKeyNot($ignoreSourceId);
        }

        // The schema stores URLs as TEXT, so serialize writes per Superblog instead of indexing that column.
        if ($query->exists()) {
            throw ValidationException::withMessages(['url' => 'Flödet finns redan i magasinet.']);
        }
    }
}
