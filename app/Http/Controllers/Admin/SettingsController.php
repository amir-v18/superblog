<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\AppSetting;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\View\View;

/** Admin-only application settings. Today: the interval and daily cap for scheduled RSS fetching. */
class SettingsController extends Controller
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

    public function edit(): View
    {
        Gate::authorize('manage-settings');
        $interval = AppSetting::rssFetchInterval();

        return view('admin.settings.edit', [
            'interval' => $interval,
            'presets' => self::INTERVAL_PRESETS,
            'dailyLimit' => AppSetting::rssDailyLimit(),
        ]);
    }

    public function update(Request $request): RedirectResponse
    {
        Gate::authorize('manage-settings');

        $validated = $request->validate([
            'rss_interval' => ['required', 'string', 'in:off,custom,'.implode(',', array_keys(self::INTERVAL_PRESETS))],
            'rss_interval_custom' => [
                'exclude_unless:rss_interval,custom', 'required', 'integer',
                'min:'.AppSetting::MIN_RSS_FETCH_INTERVAL, 'max:'.AppSetting::MAX_RSS_FETCH_INTERVAL,
            ],
            'rss_daily_limit' => ['required', 'integer', 'min:1', 'max:'.AppSetting::MAX_RSS_DAILY_LIMIT],
        ], [
            'rss_interval.required' => 'Välj hur ofta flödena ska hämtas.',
            'rss_interval.in' => 'Välj ett av alternativen för hämtningsintervall.',
            'rss_interval_custom.required' => 'Ange antal minuter för det anpassade intervallet.',
            'rss_interval_custom.integer' => 'Ange intervallet i hela minuter.',
            'rss_interval_custom.min' => 'Intervallet måste vara minst 15 minuter.',
            'rss_interval_custom.max' => 'Intervallet får vara högst 24 timmar (1 440 minuter).',
            'rss_daily_limit.required' => 'Ange max antal nya artiklar per flöde och dygn.',
            'rss_daily_limit.integer' => 'Ange antalet som ett heltal.',
            'rss_daily_limit.min' => 'Antalet måste vara minst 1.',
            'rss_daily_limit.max' => 'Antalet får vara högst 500.',
        ]);

        $minutes = match ($validated['rss_interval']) {
            'off' => null,
            'custom' => (int) $validated['rss_interval_custom'],
            default => (int) $validated['rss_interval'],
        };
        AppSetting::setRssFetchInterval($minutes);
        AppSetting::setRssDailyLimit((int) $validated['rss_daily_limit']);

        return to_route('admin.settings.edit')->with('status', $minutes === null
            ? 'Inställningarna har sparats. Schemalagd hämtning är avstängd.'
            : 'Inställningarna har sparats. Aktiva flöden hämtas nu automatiskt '.self::describe($minutes).'.');
    }

    public static function describe(int $minutes): string
    {
        $label = self::INTERVAL_PRESETS[$minutes] ?? ($minutes % 60 === 0 ? 'var '.($minutes / 60).':e timme' : "var {$minutes}:e minut");

        return mb_strtolower($label);
    }
}
