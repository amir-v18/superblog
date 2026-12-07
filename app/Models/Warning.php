<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * A problem staff should see in one place: a failing RSS feed (error) or a failed AI rewrite (warning).
 * One open row per type and subject; repeats bump occurrences. Rows resolve automatically when the problem is
 * gone, or an admin marks them handled. Editors can only report them to admins.
 */
class Warning extends Model
{
    public const TYPE_RSS_FETCH_FAILED = 'rss_fetch_failed';

    public const TYPE_AI_REWRITE_FAILED = 'ai_rewrite_failed';

    /** Publicera skipped a selected article that fails a publication check; the message says what to fix. */
    public const TYPE_PUBLICATION_BLOCKED = 'publication_blocked';

    /** The automatic AI illustration for an RSS article could not be created. */
    public const TYPE_AI_IMAGE_FAILED = 'ai_image_failed';

    /** Saved customer/product anchor text was still in the article after backlink removal. */
    public const TYPE_BACKLINK_CLEANUP_FAILED = 'backlink_cleanup_failed';

    /** Service-wide (no magazine): the AI provider refuses every request. Shown to all staff. */
    public const TYPE_AI_SERVICE_UNAVAILABLE = 'ai_service_unavailable';

    public const SEVERITY_ERROR = 'error';

    public const SEVERITY_WARNING = 'warning';

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return [
            'occurrences' => 'integer',
            'last_occurred_at' => 'datetime',
            'reported_at' => 'datetime',
            'resolved_at' => 'datetime',
        ];
    }

    public function superblog(): BelongsTo
    {
        return $this->belongsTo(Superblog::class);
    }

    public function rssSource(): BelongsTo
    {
        return $this->belongsTo(RssSource::class);
    }

    public function article(): BelongsTo
    {
        return $this->belongsTo(Article::class);
    }

    public function reporter(): BelongsTo
    {
        return $this->belongsTo(User::class, 'reported_by');
    }

    public function scopeOpen(Builder $query): Builder
    {
        return $query->whereNull('resolved_at');
    }

    /** Admins see every warning; editors see their assigned magazines' warnings and the service-wide ones. */
    public function scopeVisibleTo(Builder $query, User $user): Builder
    {
        if (! $user->canAccessAdmin()) {
            return $query->whereRaw('1 = 0');
        }

        if ($user->is_super_admin) {
            return $query;
        }

        return $query->where(fn (Builder $visible) => $visible
            ->whereNull('superblog_id')
            ->orWhereHas('superblog', fn (Builder $superblogs) => $superblogs->accessibleTo($user)));
    }

    public function isError(): bool
    {
        return $this->severity === self::SEVERITY_ERROR;
    }

    public function title(): string
    {
        return match ($this->type) {
            self::TYPE_RSS_FETCH_FAILED => 'RSS-flödet kunde inte hämtas',
            self::TYPE_AI_REWRITE_FAILED => 'AI-omskrivningen misslyckades',
            self::TYPE_AI_SERVICE_UNAVAILABLE => 'AI-tjänsten är blockerad',
            self::TYPE_AI_IMAGE_FAILED => 'AI-bilden kunde inte skapas',
            self::TYPE_PUBLICATION_BLOCKED => 'Artikeln kunde inte publiceras',
            self::TYPE_BACKLINK_CLEANUP_FAILED => 'Kundlänk kunde inte tas bort helt',
            default => 'Varning',
        };
    }

    /** Where staff fix the problem: the feed (admins) or its items (editors), or the article editor. */
    public function targetUrl(User $user): ?string
    {
        if ($this->type === self::TYPE_RSS_FETCH_FAILED && $this->rss_source_id) {
            return $user->can('update', $this->superblog)
                ? route('admin.superblogs.edit', [$this->superblog_id, 'flik' => 'floden'])
                : route('admin.superblogs.rss-sources.items.index', [$this->superblog_id, $this->rss_source_id]);
        }

        if (in_array($this->type, [self::TYPE_AI_REWRITE_FAILED, self::TYPE_AI_IMAGE_FAILED, self::TYPE_PUBLICATION_BLOCKED, self::TYPE_BACKLINK_CLEANUP_FAILED], true) && $this->article_id) {
            return route('admin.superblogs.articles.edit', [$this->superblog_id, $this->article_id]);
        }

        return null;
    }

    public function targetLabel(): string
    {
        return match ($this->type) {
            self::TYPE_RSS_FETCH_FAILED => 'Gå till flödet',
            self::TYPE_AI_REWRITE_FAILED, self::TYPE_AI_IMAGE_FAILED, self::TYPE_PUBLICATION_BLOCKED, self::TYPE_BACKLINK_CLEANUP_FAILED => 'Gå till artikeln',
            default => 'Öppna',
        };
    }
}
