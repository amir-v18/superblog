<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\SaveSuperblogRequest;
use App\Models\Article;
use App\Models\Superblog;
use App\Models\Template;
use App\Support\ArticlePublicationPlan;
use App\Support\SuperblogPublishingReadiness;
use App\Support\Theme;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

class SuperblogController extends Controller
{
    public function create(): View
    {
        Gate::authorize('create', Superblog::class);

        return view('admin.superblogs.form', [
            'superblog' => new Superblog,
            'templates' => $this->availableTemplates(),
        ]);
    }

    public function store(SaveSuperblogRequest $request): RedirectResponse
    {
        try {
            $superblog = DB::transaction(function () use ($request) {
                // A new magazine starts in its template's own theme from config/templates.php, so a newspaper
                // template opens looking like a newspaper. A template missing there gets the general default.
                $theme = Theme::forTemplate(Template::find($request->validated('template_id'))) ?? Theme::DEFAULT;

                $superblog = $request->user()->superblogs()->create([
                    ...$request->superblogAttributes(),
                    'rss_fetch_interval_minutes' => Superblog::DEFAULT_RSS_FETCH_INTERVAL_MINUTES,
                    'settings' => ['theme' => ['name' => $theme]],
                ]);
                // Ownership alone does not grant access: the policy uses staff assignments.
                $superblog->staff()->attach($request->user()->getKey());

                return $superblog;
            });
        } catch (UniqueConstraintViolationException $exception) {
            $this->duplicateError();
        }

        return to_route('admin.superblogs.edit', $superblog)->with('status', 'Magasinet har skapats.');
    }

    public function edit(Request $request, Superblog $superblog, SuperblogPublishingReadiness $publishingReadiness, ArticlePublicationPlan $publicationPlan): View|RedirectResponse
    {
        Gate::authorize('view', $superblog);
        $canManageSettings = Gate::allows('update', $superblog);
        $tab = $request->query('flik');

        if (! $canManageSettings && ! in_array($tab, ['innehall', 'skriv-artikel', 'publicera'], true)) {
            return to_route('admin.superblogs.edit', [$superblog, 'flik' => 'innehall']);
        }

        $manualArticles = null;
        $rssArticles = null;
        $hasActiveAiRewrites = false;

        if ($tab === 'innehall') {
            $hasActiveAiRewrites = $superblog->articles()
                ->where('source_type', 'rss')
                ->where(fn ($query) => $query->whereIn('ai_status', ['queued', 'processing'])
                    ->orWhereIn('ai_image_status', Article::AI_IMAGE_PENDING))
                ->exists();
            $manualArticles = $superblog->articles()
                ->where('source_type', 'manual')
                ->orderByDesc('updated_at')
                ->orderByDesc('id')
                ->paginate(5, ['*'], 'manual_page')
                ->withQueryString();
            // The article the AI is rewriting right now comes first. A finished rewrite saves the article, so it
            // lands just below and moves one step down each time the next one finishes.
            $rssArticles = $superblog->articles()
                ->where('source_type', 'rss')
                ->orderByRaw("CASE WHEN ai_status = 'processing' THEN 0 ELSE 1 END")
                ->orderByDesc('updated_at')
                ->orderByDesc('id')
                ->paginate(5, ['*'], 'rss_page')
                ->withQueryString();

            $paginationSection = request()->header('X-Pagination-Section');
            if (request()->ajax() && in_array($paginationSection, ['manual', 'rss'], true)) {
                $articles = $paginationSection === 'manual' ? $manualArticles : $rssArticles;
                $group = [
                    'key' => $paginationSection,
                    'label' => $paginationSection === 'manual' ? 'Manuella artiklar' : 'RSS-artiklar',
                    'articles' => $articles,
                ];

                return view('admin.superblogs._article-section', compact('group', 'superblog'));
            }
        }
        $publicationSummary = null;
        $publicationErrors = [];
        $publicationCanSubmit = false;

        if ($tab === 'publicera') {
            $publicationSummary = $publicationPlan->for($superblog, $canManageSettings);
            $publicationSummary['selected_count'] = $publicationSummary['selected'];
            $publicationErrors = $publicationSummary['publish_superblog'] ? $publishingReadiness->errorsFor($superblog) : [];
            $publicationCanSubmit = $publicationSummary['has_pending']
                && $publicationSummary['blocked']->isEmpty()
                && $publicationErrors === [];
        }

        return view('admin.superblogs.edit', [
            'superblog' => $superblog,
            'canManageSettings' => $canManageSettings,
            // withCount adds rss_items_count with one query, instead of one count per feed in the view.
            'rssSources' => $canManageSettings ? $superblog->rssSources()->withCount('rssItems')->orderBy('name')->get() : collect(),
            // Same rule as the dashboard: only published articles count, drafts do not.
            'publishedArticlesCount' => $superblog->articles()->where('status', 'published')->count(),
            'manualArticles' => $manualArticles,
            'rssArticles' => $rssArticles,
            'hasActiveAiRewrites' => $hasActiveAiRewrites,
            'publicationSummary' => $publicationSummary,
            'publicationErrors' => $publicationErrors,
            'publicationCanSubmit' => $publicationCanSubmit,
        ]);
    }

    public function show(Superblog $superblog): RedirectResponse
    {
        Gate::authorize('view', $superblog);

        return to_route('admin.superblogs.edit', $superblog);
    }

    public function update(SaveSuperblogRequest $request, Superblog $superblog): RedirectResponse
    {
        try {
            $superblog->update($request->superblogAttributes());
        } catch (UniqueConstraintViolationException $exception) {
            $this->duplicateError();
        }

        return to_route('admin.superblogs.edit', $superblog)->with('status', 'Magasinet har sparats.');
    }

    public function unpublish(Superblog $superblog): RedirectResponse
    {
        Gate::authorize('update', $superblog);

        $wasPublished = DB::transaction(function () use ($superblog): bool {
            $lockedSuperblog = Superblog::query()->lockForUpdate()->findOrFail($superblog->getKey());
            $wasPublished = $lockedSuperblog->status === 'published';

            if ($wasPublished) {
                // Taking a site offline must not alter the publication history of its articles.
                $lockedSuperblog->update(['status' => 'draft']);
            }

            return $wasPublished;
        });

        $message = $wasPublished
            ? 'Magasinet är avpublicerat. Artiklar och publiceringsdatum är oförändrade.'
            : 'Magasinet var redan avpublicerat.';

        return to_route('admin.superblogs.edit', [$superblog, 'flik' => 'publicera'])->with('status', $message);
    }

    public function confirmDeletion(Superblog $superblog): View
    {
        Gate::authorize('view', $superblog);
        Gate::authorize('delete', $superblog);

        return view('admin.superblogs.delete', compact('superblog'));
    }

    public function destroy(Superblog $superblog): RedirectResponse
    {
        Gate::authorize('delete', $superblog);

        DB::transaction(function () use ($superblog): void {
            $lockedSuperblog = Superblog::query()->lockForUpdate()->findOrFail($superblog->getKey());

            $rssItemsAreUsedElsewhere = Article::query()
                ->where('superblog_id', '!=', $lockedSuperblog->getKey())
                ->whereHas('rssItem.rssSource', fn ($query) => $query->where('superblog_id', $lockedSuperblog->getKey()))
                ->exists();

            if ($rssItemsAreUsedElsewhere) {
                throw ValidationException::withMessages([
                    'superblog' => 'Magasinet har RSS-poster som är kopplade till artiklar i ett annat magasin. Rätta kopplingarna innan du tar bort det.',
                ]);
            }

            // Remove articles before their RSS sources so a source cascade cannot reach an article in another Superblog.
            $lockedSuperblog->articles()->delete();
            $lockedSuperblog->rssSources()->delete();
            $lockedSuperblog->delete();
        });

        return to_route('admin.dashboard')->with('status', 'Magasinet har tagits bort.');
    }

    private function duplicateError(): never
    {
        // Unique database constraints also protect against concurrent form submissions.
        throw ValidationException::withMessages(['name' => 'Namnet eller webbadressen används redan av ett annat magasin. Välj ett annat.']);
    }

    private function availableTemplates()
    {
        return Template::query()
            ->where('is_active', true)
            ->orderBy('name')
            ->get();
    }
}
