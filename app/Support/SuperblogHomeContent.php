<?php

namespace App\Support;

use App\Models\Superblog;

class SuperblogHomeContent
{
    public function __construct(private readonly ArticlePublicationSnapshot $snapshots) {}

    /** Articles per homepage page. Page 1 fills the template's front-page slots; later pages show a plain grid. */
    public const PER_PAGE = 9;

    /** Manual articles in "Mest lästa"; once there are more, the next ones go to the "Aktuellt just nu" ticker. */
    public const MOST_READ = 5;

    public const TICKER = 10;

    public function for(Superblog $superblog): array
    {
        $articles = $superblog->articles();

        // Live previews and public pages both read the frozen version until an explicit publication action.
        if ($superblog->status === 'published') {
            $articles->where('status', 'published')
                ->whereNotNull('published_at')
                ->whereNotNull('published_snapshot');
        } else {
            $articles->where('is_selected_for_publication', true);
        }

        // ?sida=N keeps the page in the URL for both the public site and the preview. Laravel reads it from the
        // request and treats a missing or invalid value as page 1.
        $articlePages = $articles
            ->with(['image', 'rssItem'])
            ->orderByDesc('published_at')
            ->orderByDesc('id')
            ->paginate(self::PER_PAGE, ['*'], 'sida');

        // A page past the end is not a page; page 1 always exists, even for an empty magazine.
        abort_if($articlePages->currentPage() > 1 && $articlePages->isEmpty(), 404);

        $articles = $articlePages->getCollection();

        if ($superblog->status === 'published') {
            $articles = $articles->map(fn ($article) => $this->snapshots->apply($article));
        }

        $manualArticles = $superblog->articles()
            ->where('source_type', 'manual')
            ->where('status', 'published')
            ->whereNotNull('published_at');

        if ($superblog->status === 'published') {
            $manualArticles->whereNotNull('published_snapshot');
        } else {
            $manualArticles->where('is_selected_for_publication', true);
        }

        $manualArticles = $manualArticles
            ->orderByDesc('published_at')
            ->orderByDesc('id')
            ->limit(self::MOST_READ + self::TICKER)
            ->with(['image', 'rssItem'])
            ->get();

        if ($superblog->status === 'published') {
            $manualArticles = $manualArticles->map(fn ($article) => $this->snapshots->apply($article));
        }

        // Both lists hold manual articles only, newest first, and "Mest lästa" takes the first five. While they all fit
        // there, the "Aktuellt just nu" ticker runs the same ones; once there are more, it runs only the ones that do
        // not fit (decided 9 December 2026).
        // The cards show the magazine's byline for articles without their own, without a query per card.
        $articles->each(fn ($article) => $article->setRelation('superblog', $superblog));
        $manualArticles->each(fn ($article) => $article->setRelation('superblog', $superblog));

        $tickerArticles = $manualArticles->count() > self::MOST_READ
            ? $manualArticles->slice(self::MOST_READ)->values()
            : $manualArticles;
        $manualArticles = $manualArticles->take(self::MOST_READ)->values();

        return [
            'theme' => Theme::forSuperblog($superblog),
            'articles' => $articles,
            'articlePages' => $articlePages,
            'manualArticles' => $manualArticles,
            'tickerArticles' => $tickerArticles,
        ];
    }

    /**
     * The folder of the template's site views, selected by its immutable seed key. An unknown legacy key
     * gets the code-controlled default site so every Superblog can still be rendered.
     */
    public function siteFor(Superblog $superblog): string
    {
        $templates = config('templates.list', []);
        $default = $templates[config('templates.default')] ?? [];

        return $templates[(string) $superblog->template?->seed_key]['site']
            ?? $default['site']
            ?? 'templates.news';
    }
}
