<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

#[Fillable(['superblog_id', 'name', 'url', 'is_active', 'last_fetched_at', 'last_scheduled_fetch_at'])]
class RssSource extends Model
{
    /** Failed fetches in a row after which the feed is paused until staff turn it on again. */
    public const PAUSE_AFTER_FAILURES = 5;

    /** A scheduled fetch reads the whole feed, without asking "has it changed?", at least this often. */
    public const FULL_FETCH_EVERY_HOURS = 24;

    protected function casts(): array
    {
        return [
            'is_active' => 'boolean',
            'last_fetched_at' => 'datetime',
            'last_scheduled_fetch_at' => 'datetime',
            'consecutive_failures' => 'integer',
            'paused_at' => 'datetime',
            'last_full_fetch_at' => 'datetime',
        ];
    }

    /** Paused by the fetcher after repeated failures, not switched off by staff. */
    public function isPausedAfterFailures(): bool
    {
        return ! $this->is_active && $this->paused_at !== null;
    }

    public function superblog(): BelongsTo
    {
        return $this->belongsTo(Superblog::class);
    }

    public function rssItems(): HasMany
    {
        return $this->hasMany(RssItem::class);
    }
}
