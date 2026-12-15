<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Superblog;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;

/**
 * A magazine's own automation, under Flöden (decided 9 December 2026): how often its feeds are fetched, how many
 * new RSS articles it gets a day, and whether those articles publish themselves.
 */
class SuperblogAutomationController extends Controller
{
    /** Minutes => label. "Anpassat" allows any whole number of minutes in the same 15–1440 range. */
    public const INTERVAL_PRESETS = [
        15 => 'Var 15:e minut',
        30 => 'Var 30:e minut',
        60 => 'Varje timme',
        120 => 'Varannan timme',
        360 => 'Var 6:e timme',
        720 => 'Var 12:e timme',
        1440 => 'En gång per dygn',
    ];

    public function update(Request $request, Superblog $superblog): RedirectResponse
    {
        Gate::authorize('update', $superblog);

        $validated = $request->validate([
            'rss_interval' => ['required', 'string', 'in:off,custom,'.implode(',', array_keys(self::INTERVAL_PRESETS))],
            'rss_interval_custom' => [
                'exclude_unless:rss_interval,custom', 'required', 'integer',
                'min:'.Superblog::MIN_RSS_FETCH_INTERVAL, 'max:'.Superblog::MAX_RSS_FETCH_INTERVAL,
            ],
            'rss_daily_limit' => ['required', 'integer', 'min:1', 'max:'.Superblog::MAX_RSS_DAILY_LIMIT],
            'auto_publish_rss' => ['sometimes', 'boolean'],
        ], [
            'rss_interval.required' => 'Välj hur ofta flödena ska hämtas.',
            'rss_interval.in' => 'Välj ett av alternativen för hämtningsintervall.',
            'rss_interval_custom.required' => 'Ange antal minuter för det anpassade intervallet.',
            'rss_interval_custom.integer' => 'Ange intervallet i hela minuter.',
            'rss_interval_custom.min' => 'Intervallet måste vara minst 15 minuter.',
            'rss_interval_custom.max' => 'Intervallet får vara högst 24 timmar (1 440 minuter).',
            'rss_daily_limit.required' => 'Ange max antal nya artiklar per dygn.',
            'rss_daily_limit.integer' => 'Ange antalet som ett heltal.',
            'rss_daily_limit.min' => 'Antalet måste vara minst 1.',
            'rss_daily_limit.max' => 'Antalet får vara högst 500.',
        ]);

        $minutes = match ($validated['rss_interval']) {
            'off' => null,
            'custom' => (int) $validated['rss_interval_custom'],
            default => (int) $validated['rss_interval'],
        };

        $superblog->fill([
            'rss_fetch_interval_minutes' => $minutes,
            'rss_daily_limit' => (int) $validated['rss_daily_limit'],
            // An unchecked checkbox sends nothing, so a missing value means off.
            'auto_publish_rss' => $request->boolean('auto_publish_rss'),
        ]);
        // A new interval or cap starts the clock again: the active feeds are fetched on the next scheduler minute
        // (decided 9 December 2026), within what is left of today's cap.
        $fetchSoon = $minutes !== null && $superblog->isDirty(['rss_fetch_interval_minutes', 'rss_daily_limit']);
        $superblog->save();
        if ($fetchSoon) {
            // Without the cache validators, so the next fetch reads the whole feed and can take posts skipped
            // earlier today, now that the cap may have room.
            $superblog->rssSources()->update(['last_scheduled_fetch_at' => null, 'etag' => null, 'last_modified' => null]);
        }

        return to_route('admin.superblogs.edit', [$superblog, 'flik' => 'floden'])->with('status', match (true) {
            $minutes === null => 'Inställningarna har sparats. Schemalagd hämtning är avstängd.',
            $fetchSoon => 'Inställningarna har sparats. Aktiva flöden hämtas inom en minut och sedan '.self::describe($minutes).'.',
            default => 'Inställningarna har sparats. Aktiva flöden hämtas '.self::describe($minutes).'.',
        });
    }

    public static function describe(int $minutes): string
    {
        $label = self::INTERVAL_PRESETS[$minutes] ?? ($minutes % 60 === 0 ? 'var '.($minutes / 60).':e timme' : "var {$minutes}:e minut");

        return mb_strtolower($label);
    }
}
