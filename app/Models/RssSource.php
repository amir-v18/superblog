<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

#[Fillable(['superblog_id', 'name', 'url', 'is_active', 'daily_limit', 'last_fetched_at', 'last_scheduled_fetch_at'])]
class RssSource extends Model
{
    /** Matches the column default, so a new unsaved source shows the same cap. */
    protected $attributes = ['daily_limit' => 5];

    protected function casts(): array
    {
        return [
            'is_active' => 'boolean',
            'daily_limit' => 'integer',
            'last_fetched_at' => 'datetime',
            'last_scheduled_fetch_at' => 'datetime',
        ];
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
