<?php

namespace App\Support;

use App\Models\Article;
use App\Models\Superblog;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Str;
use Illuminate\View\View;

/**
 * Reader search on a magazine and in the builder's preview (decided 14 December 2026). It searches the articles the
 * page shows (see search()): their title, meta description, body text, sources and links. Every word of the search must appear
 * somewhere in those; articles whose title matches come first, then the newest. Plain SQL LIKE, without a search
 * index, which is enough for a magazine's few thousand articles.
 */
class ArticleSearch
{
    public const PER_PAGE = 10;

    public const MIN_LENGTH = 2;

    public const MAX_LENGTH = 100;

    /** At most this many words count; the rest of a long search is ignored. */
    public const MAX_WORDS = 5;

    public function __construct(private readonly ArticlePublicationSnapshot $snapshots) {}

    /** The search as typed, trimmed and with single spaces, at most MAX_LENGTH characters. */
    public static function normalize(mixed $search): string
    {
        return is_string($search) ? Str::limit(Str::squish($search), self::MAX_LENGTH, '') : '';
    }

    public static function isSearchable(string $search): bool
    {
        return mb_strlen($search) >= self::MIN_LENGTH;
    }

    /**
     * The search page inside the template's own article layout, like the fixed pages. The public page and the preview
     * of a published magazine search the published version; the preview of an offline magazine the working version.
     */
    public function view(Superblog $superblog, mixed $search, bool $isPreview): View
    {
        $query = self::normalize($search);
        $results = self::isSearchable($query)
            ? $this->search($superblog, $query, workingVersion: $isPreview && $superblog->status !== 'published')
            : null;
        $articlePage = app(ArticlePage::class);
        $templates = config('templates.list', []);

        return view('templates.search', [
            'layout' => $templates[(string) $superblog->template?->seed_key]['page_layout']
                ?? $templates[config('templates.default')]['page_layout']
                ?? 'layouts.public',
            'query' => $query,
            'results' => $results,
            'introductions' => $results?->getCollection()
                ->mapWithKeys(fn (Article $article) => [$article->getKey() => $articlePage->introduction($article)])
                ->all() ?? [],
            'articleUrls' => $results?->getCollection()
                ->mapWithKeys(fn (Article $article) => [$article->getKey() => $isPreview
                    ? route('admin.superblogs.preview.article', [$superblog, $article])
                    : PublicSite::articleUrl($superblog, $article->published_slug)])
                ->all() ?? [],
            'theme' => Theme::forSuperblog($superblog),
            'superblog' => $superblog,
            'siteName' => $superblog->name,
            'homeUrl' => $isPreview ? route('admin.superblogs.preview', $superblog) : PublicSite::homeUrl($superblog),
            'searchUrl' => self::url($superblog, $isPreview),
            'isPreview' => $isPreview,
            'pageLinks' => MagazinePages::links($superblog, $isPreview),
        ]);
    }

    /** The search page; the preview has its own, which searches what the preview shows. */
    public static function url(Superblog $superblog, bool $isPreview): string
    {
        return $isPreview ? route('admin.superblogs.preview.search', $superblog) : PublicSite::searchUrl($superblog);
    }

    /**
     * The articles the magazine shows: on a published magazine the published version of its published articles; with
     * $workingVersion (the builder's preview of an offline magazine) the saved version of the articles selected for
     * publication, the same ones the preview's front page lists.
     */
    public function search(Superblog $superblog, string $search, bool $workingVersion = false): LengthAwarePaginator
    {
        $words = array_slice(array_values(array_unique(preg_split('/\s+/u', mb_strtolower($search), -1, PREG_SPLIT_NO_EMPTY))), 0, self::MAX_WORDS);

        $query = $superblog->articles()->getQuery();
        $workingVersion
            ? $query->where('is_selected_for_publication', true)
            : $query->where('status', 'published')->whereNotNull('published_at')->whereNotNull('published_snapshot');

        [$title, $description, $text, $links] = $this->searchedText($query, $workingVersion);

        foreach ($words as $word) {
            $pattern = '%'.self::escapeLike($word).'%';
            $like = fn (string $sql): string => "lower({$sql}) like ? escape '!'";

            $query->where(fn (Builder $any) => $any
                ->whereRaw($like($title), [$pattern])
                ->orWhereRaw($like($description), [$pattern])
                ->orWhereRaw($like($text), [$pattern])
                // Sources and links: the RSS item's headline and address, the brand link and the customer links in
                // the text (address and link text). Published: as frozen in the snapshot; working: the saved rows.
                ->when($links !== null,
                    fn (Builder $q) => $q->orWhereRaw($like($links), [$pattern]),
                    fn (Builder $q) => $q->orWhereHas('articleLinks', fn (Builder $link) => $link
                        ->whereRaw($like($link->qualifyColumn('url')), [$pattern])
                        ->orWhereRaw($like("coalesce({$link->qualifyColumn('anchor_text')}, '')"), [$pattern])))
                // The RSS feed the article came from, by name or address (shown as the source's publisher).
                ->orWhereHas('rssItem', fn (Builder $item) => $item
                    ->whereRaw($like($item->qualifyColumn('title')), [$pattern])
                    ->orWhereRaw($like($item->qualifyColumn('url')), [$pattern])
                    ->orWhereHas('rssSource', fn (Builder $feed) => $feed
                        ->whereRaw($like($feed->qualifyColumn('name')), [$pattern])
                        ->orWhereRaw($like($feed->qualifyColumn('url')), [$pattern]))));
        }

        $results = $query
            ->orderByRaw("case when lower({$title}) like ? escape '!' then 0 else 1 end", ['%'.self::escapeLike(mb_strtolower($search)).'%'])
            ->orderByDesc('published_at')
            ->orderByDesc('id')
            ->with('image')
            ->paginate(self::PER_PAGE, ['*'], 'sida')
            ->withQueryString();

        $results->setCollection($results->getCollection()->map(function (Article $article) use ($superblog, $workingVersion): Article {
            $article = $workingVersion ? $article : $this->snapshots->apply($article);
            $article->setRelation('superblog', $superblog);

            return $article;
        }));

        return $results;
    }

    /**
     * SQL for the title, meta description and body text: from the published snapshot, or from the article's own
     * columns for the working version. The snapshot is stored as escaped JSON (å as \u00e5), so it is read through
     * the JSON functions, which decode it. On MySQL the body is the article document's "text" values only, so words
     * like "paragraph" from the document's structure never match; an old HTML body is searched as it is. SQLite (the
     * tests) has no wildcard paths and searches the whole stored body.
     *
     * The fourth value is the snapshot's sources and links (null for the working version, which searches the
     * article_links rows instead).
     *
     * @return array{string, string, string, ?string}
     */
    private function searchedText(Builder $query, bool $workingVersion): array
    {
        $model = $query->getModel();
        $mysql = in_array($query->getConnection()->getDriverName(), ['mysql', 'mariadb'], true);

        if ($workingVersion) {
            $body = $model->qualifyColumn('content');

            return [
                $model->qualifyColumn('title'),
                "coalesce({$model->qualifyColumn('meta_description')}, '')",
                $mysql ? "(case when json_valid({$body}) then json_extract({$body}, '$**.text') else {$body} end)" : "coalesce({$body}, '')",
                null,
            ];
        }

        $column = $model->qualifyColumn('published_snapshot');

        if ($mysql) {
            $body = "json_unquote(json_extract({$column}, '$.content'))";

            return [
                "json_unquote(json_extract({$column}, '$.title'))",
                "coalesce(json_unquote(json_extract({$column}, '$.meta_description')), '')",
                "(case when json_valid({$body}) then json_extract({$body}, '$**.text') else {$body} end)",
                // Only the values, so the keys ("url", "type", "brand") never match. Null when an old snapshot has none.
                "coalesce(json_extract({$column}, '$.sources[*].name', '$.sources[*].url', '$.article_links[*].url', '$.article_links[*].anchor_text'), '')",
            ];
        }

        return [
            "json_extract({$column}, '$.title')",
            "coalesce(json_extract({$column}, '$.meta_description'), '')",
            "coalesce(json_extract({$column}, '$.content'), '')",
            "coalesce(json_extract({$column}, '$.sources'), '') || coalesce(json_extract({$column}, '$.article_links'), '')",
        ];
    }

    /** "!" escapes LIKE's wildcards: it means the same on MySQL and SQLite, unlike a backslash. */
    private static function escapeLike(string $value): string
    {
        return str_replace(['!', '%', '_'], ['!!', '!%', '!_'], $value);
    }
}
