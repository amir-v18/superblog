<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;

/** Application-wide settings that admins change at runtime (not secrets; those stay in the environment). */
#[Fillable(['key', 'value'])]
class AppSetting extends Model
{
    public const RSS_FETCH_INTERVAL_MINUTES = 'rss_fetch_interval_minutes';

    public const MIN_RSS_FETCH_INTERVAL = 15;

    public const MAX_RSS_FETCH_INTERVAL = 1440;

    /** Minutes between scheduled fetches, or null when scheduled fetching is off (the default). */
    public static function rssFetchInterval(): ?int
    {
        $value = static::query()->where('key', self::RSS_FETCH_INTERVAL_MINUTES)->value('value');

        return is_numeric($value) && (int) $value >= self::MIN_RSS_FETCH_INTERVAL && (int) $value <= self::MAX_RSS_FETCH_INTERVAL
            ? (int) $value
            : null;
    }

    public static function setRssFetchInterval(?int $minutes): void
    {
        static::query()->updateOrCreate(['key' => self::RSS_FETCH_INTERVAL_MINUTES], ['value' => $minutes === null ? null : (string) $minutes]);
    }
}
