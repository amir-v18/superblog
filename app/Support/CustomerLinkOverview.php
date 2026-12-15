<?php

namespace App\Support;

use App\Models\ArticleLink;
use App\Models\Superblog;
use App\Models\User;
use Illuminate\Support\Collection;

/**
 * Figures for the Kundlänkar page: every saved customer link (brand links under Källor and links in the text) in the
 * magazines the user can manage, grouped by customer and by magazine. A customer is a link host without a leading
 * "www." (CustomerUrl::host), the same rule the removal uses. The saved links follow the working text of each
 * article, drafts included.
 */
class CustomerLinkOverview
{
    /** @var array<int, Collection<int, array<string, mixed>>> */
    private array $rows = [];

    /**
     * @return Collection<int, array{host: string, url: string, anchor_text: string, in_text: bool, article_id: int, article_title: string, article_status: string, superblog_id: int}>
     */
    public function rows(User $user): Collection
    {
        return $this->rows[$user->getKey()] ??= ArticleLink::query()
            ->join('articles', 'articles.id', '=', 'article_links.article_id')
            ->whereIn('articles.superblog_id', Superblog::query()->accessibleTo($user)->select('id'))
            ->whereIn('article_links.type', ['brand', 'product', 'service'])
            ->orderBy('articles.superblog_id')->orderByDesc('articles.id')->orderBy('article_links.id')
            ->get(['article_links.url', 'article_links.type', 'article_links.anchor_text', 'articles.id as article_id', 'articles.title as article_title', 'articles.status as article_status', 'articles.superblog_id'])
            ->map(fn (ArticleLink $link): ?array => ($host = $this->hostOf((string) $link->url)) === null ? null : [
                'host' => $host,
                'url' => (string) $link->url,
                'anchor_text' => (string) $link->anchor_text,
                'in_text' => $link->type !== 'brand',
                'article_id' => (int) $link->article_id,
                'article_title' => (string) $link->article_title,
                'article_status' => (string) $link->article_status,
                'superblog_id' => (int) $link->superblog_id,
            ])
            ->filter()
            ->values();
    }

    /** @return array{links: int, customers: int, magazines: int, articles: int} */
    public function totals(User $user): array
    {
        $rows = $this->rows($user);

        return [
            'links' => $rows->count(),
            'customers' => $rows->pluck('host')->unique()->count(),
            'magazines' => $rows->pluck('superblog_id')->unique()->count(),
            'articles' => $rows->pluck('article_id')->unique()->count(),
        ];
    }

    /** Sort orders for the customer list: the column and whether it starts with the largest value. */
    /** Each column also has "<key>-omvand", the opposite direction (clicking a sorted heading again). */
    public const CUSTOMER_SORTS = [
        'lankar' => ['links', 'desc'], 'lankar-omvand' => ['links', 'asc'],
        'artiklar' => ['articles', 'desc'], 'artiklar-omvand' => ['articles', 'asc'],
        'magasin' => ['magazines', 'desc'], 'magasin-omvand' => ['magazines', 'asc'],
        'kund' => ['host', 'asc'], 'kund-omvand' => ['host', 'desc'],
    ];

    /**
     * Customers, sorted by $sort (CUSTOMER_SORTS, most links first by default; ties by domain); $search keeps those
     * whose domain contains it.
     *
     * @return Collection<int, array{host: string, links: int, articles: int, magazines: int}>
     */
    public function customers(User $user, ?string $search = null, string $sort = 'lankar'): Collection
    {
        [$column, $direction] = self::CUSTOMER_SORTS[$sort] ?? self::CUSTOMER_SORTS['lankar'];
        $search = mb_strtolower(trim((string) $search));

        return $this->rows($user)
            ->groupBy('host')
            ->map(fn (Collection $rows, string $host): array => [
                'host' => $host,
                'links' => $rows->count(),
                'articles' => $rows->pluck('article_id')->unique()->count(),
                'magazines' => $rows->pluck('superblog_id')->unique()->count(),
            ])
            ->filter(fn (array $customer): bool => $search === '' || str_contains($customer['host'], $search))
            ->sortBy([[$column, $direction], ['host', 'asc']])
            ->values();
    }

    /**
     * Every magazine the user can manage, with its customer links in total and its number of customers.
     *
     * @return Collection<int, array{superblog: Superblog, links: int, customers: int}>
     */
    public function magazines(User $user): Collection
    {
        $rows = $this->rows($user)->groupBy('superblog_id');

        return Superblog::query()->accessibleTo($user)->orderBy('name')->get(['id', 'name', 'domain'])
            ->map(fn (Superblog $superblog): array => [
                'superblog' => $superblog,
                'links' => $rows->get($superblog->getKey())?->count() ?? 0,
                'customers' => $rows->get($superblog->getKey())?->pluck('host')->unique()->count() ?? 0,
            ])
            ->sortBy([['links', 'desc'], [fn (array $magazine): string => mb_strtolower($magazine['superblog']->name), 'asc']])
            ->values();
    }

    /**
     * One customer's links, per magazine and article.
     *
     * @return Collection<int, array{superblog: Superblog, links: int, articles: Collection<int, array{id: int, title: string, status: string, links: Collection<int, array<string, mixed>>}>}>
     */
    public function customer(User $user, string $host): Collection
    {
        $rows = $this->rows($user)->where('host', $host)->groupBy('superblog_id');
        $superblogs = Superblog::query()->whereKey($rows->keys())->get(['id', 'name', 'domain'])->keyBy('id');

        return $rows
            ->map(fn (Collection $rows, int $superblogId): array => [
                'superblog' => $superblogs->get($superblogId),
                'links' => $rows->count(),
                'articles' => $rows->groupBy('article_id')->map(fn (Collection $links): array => [
                    'id' => $links->first()['article_id'],
                    'title' => $links->first()['article_title'],
                    'status' => $links->first()['article_status'],
                    'links' => $links->values(),
                ])->values(),
            ])
            ->sortByDesc('links')
            ->values();
    }

    private function hostOf(string $url): ?string
    {
        $host = parse_url(trim($url), PHP_URL_HOST);

        return is_string($host) ? CustomerUrl::host($host) : null;
    }
}
