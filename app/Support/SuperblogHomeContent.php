<?php

namespace App\Support;

use App\Models\Superblog;

class SuperblogHomeContent
{
    public function __construct(private readonly ArticlePublicationSnapshot $snapshots) {}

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

        $articles = $articles
            ->with(['image', 'rssItem'])
            ->orderByDesc('published_at')
            ->orderByDesc('id')
            ->get();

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
            ->limit(5)
            ->with(['image', 'rssItem'])
            ->get();

        if ($superblog->status === 'published') {
            $manualArticles = $manualArticles->map(fn ($article) => $this->snapshots->apply($article));
        }

        return [
            'theme' => $this->themeFor($superblog),
            'articles' => $articles,
            'manualArticles' => $manualArticles,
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

    private function themeFor(Superblog $superblog): string|array
    {
        $theme = $superblog->settings['theme'] ?? null;

        if (Theme::name($theme) !== null) {
            return $theme;
        }

        // Without a theme the page would have no colors or fonts. Until one is saved, the template's own theme
        // from the registry is used, and if it has none, the first theme.
        return Theme::forTemplate($superblog->template) ?? Theme::NAMES[0];
    }
}
