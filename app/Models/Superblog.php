<?php

namespace App\Models;

use App\Support\PublicSite;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;

#[Fillable(['user_id', 'template_id', 'name', 'domain', 'description', 'settings', 'status', 'rss_fetch_interval_minutes', 'rss_daily_limit', 'auto_publish_rss'])]
class Superblog extends Model
{
    /** A new magazine fetches its feeds every 30 minutes; the daily cap limits what that costs in AI (decided 14 December 2026). */
    public const DEFAULT_RSS_FETCH_INTERVAL_MINUTES = 30;

    public const MIN_RSS_FETCH_INTERVAL = 15;

    public const MAX_RSS_FETCH_INTERVAL = 1440;

    public const DEFAULT_RSS_DAILY_LIMIT = 5;

    public const MAX_RSS_DAILY_LIMIT = 500;

    /**
     * Model defaults: five articles a day, RSS articles publish themselves, scheduled fetching off (null). Magazines
     * created in admin start at DEFAULT_RSS_FETCH_INTERVAL_MINUTES instead (SuperblogController::store).
     */
    protected $attributes = [
        'rss_daily_limit' => self::DEFAULT_RSS_DAILY_LIMIT,
        'auto_publish_rss' => true,
    ];

    /** The byline shown when an article has none, and the default for new manual articles. */
    public function editorialByline(): string
    {
        return 'Redaktionen på '.$this->name;
    }

    /**
     * The public routes bind {superblog:domain} to the request host: PublicSite::resolve() finds the exact saved
     * domain, redirects a www/non-www twin and refuses the central host. Admin routes keep binding by id.
     */
    public function resolveRouteBinding($value, $field = null)
    {
        return $field === 'domain'
            ? PublicSite::resolve((string) $value)
            : parent::resolveRouteBinding($value, $field);
    }

    protected function casts(): array
    {
        return [
            'settings' => 'array',
            'rss_fetch_interval_minutes' => 'integer',
            'rss_daily_limit' => 'integer',
            'auto_publish_rss' => 'boolean',
        ];
    }

    public function staff(): BelongsToMany
    {
        return $this->belongsToMany(User::class);
    }

    public function scopeAccessibleTo(Builder $query, User $user): Builder
    {
        if (! $user->canAccessAdmin()) {
            return $query->whereRaw('1 = 0');
        }

        if ($user->is_super_admin) {
            return $query;
        }

        return $query->whereHas('staff', fn (Builder $staff) => $staff->whereKey($user->getKey()));
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function template(): BelongsTo
    {
        return $this->belongsTo(Template::class);
    }

    public function rssSources(): HasMany
    {
        return $this->hasMany(RssSource::class);
    }

    /** Om oss, Kontakt and Integritetspolicy, which articles() leaves out. */
    public function magazinePages(): HasMany
    {
        return $this->hasMany(Article::class)->withoutGlobalScope(Article::PAGES_SCOPE)->whereNotNull('page');
    }

    /** Ordinary articles and the magazine's pages together, for the admin routes that edit either. */
    public function articlesAndPages(): HasMany
    {
        return $this->hasMany(Article::class)->withoutGlobalScope(Article::PAGES_SCOPE);
    }

    /**
     * {article} in a route under a magazine finds pages too, so the article editor, its image and its publish
     * button work for them. Every controller then reads the article again through articles() or articlesAndPages(),
     * so a page never shows up where only ordinary articles belong, such as /articles/{slug}.
     */
    public function resolveChildRouteBinding($childType, $value, $field)
    {
        if ($childType === 'article') {
            return $this->articlesAndPages()->where($field ?? 'id', $value)->first();
        }

        return parent::resolveChildRouteBinding($childType, $value, $field);
    }

    public function articles(): HasMany
    {
        return $this->hasMany(Article::class);
    }
}
