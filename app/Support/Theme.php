<?php

namespace App\Support;

use App\Models\Superblog;
use App\Models\Template;
use Illuminate\Support\Facades\Log;

/**
 * Turns a theme (a theme name, or an array of overrides) into safe values for the <html> tag.
 *
 * Values end up inside a style attribute, and Blade escaping does not protect against CSS injection,
 * so only allowlisted keys, strict #rrggbb colors and allowlisted fonts are ever output.
 */
class Theme
{
    /**
     * Themes defined in resources/css/app.css as [data-theme='...'] blocks. The first one is the last-resort
     * fallback when a magazine is shown without a theme, so new themes go at the end.
     */
    public const NAMES = ['bondebladet', 'techenspraket', 'budbararen', 'neutral', 'skog', 'papper'];

    public const DEFAULT = 'techenspraket';

    /** Names staff see for each theme; the keys above stay ASCII because they end up in data-theme and saved settings. */
    public const LABELS = [
        'bondebladet' => 'Bondebladet',
        'techenspraket' => 'Techenspråket',
        'budbararen' => 'Budbäraren',
        'neutral' => 'Neutral',
        'skog' => 'Skog',
        'papper' => 'Papper',
    ];

    public const COLOR_KEYS = ['paper', 'white', 'ink', 'muted', 'primary', 'deep', 'line', 'pale'];

    public const FONT_KEYS = ['display', 'body'];

    /** Allowed font families (installed via @fontsource-variable) mapped to their fallback stacks. */
    public const FONTS = [
        'Newsreader Variable' => 'ui-serif, Georgia, serif',
        'DM Sans Variable' => 'ui-sans-serif, system-ui, sans-serif',
        'Space Grotesk Variable' => 'ui-sans-serif, system-ui, sans-serif',
    ];

    /**
     * The base theme name for data-theme: the string itself, or the array's 'name' key.
     * Not logged: it runs on every render (sidebar, cards), and saving is already validated against NAMES.
     */
    public static function name(string|array|null $theme): ?string
    {
        $name = is_array($theme) ? ($theme['name'] ?? null) : $theme;

        return in_array($name, self::NAMES, true) ? $name : null;
    }

    /** The display name for a theme, falling back to the capitalised key for a theme without a label. */
    public static function label(string $name): string
    {
        return self::LABELS[$name] ?? ucfirst($name);
    }

    /**
     * The magazine's saved theme name. Null means "no theme chosen": the admin shows that state
     * (grey dot, no thumbnail, nothing preselected), so there is deliberately no fallback here.
     */
    public static function nameFor(Superblog $superblog): ?string
    {
        return self::name($superblog->settings['theme'] ?? null);
    }

    /**
     * The theme a magazine's public pages are drawn with: its saved theme, else its template's own theme from the
     * registry, else the first theme. Without one the page would have no colors or fonts.
     *
     * @return string|array<string, mixed>
     */
    public static function forSuperblog(Superblog $superblog): string|array
    {
        $theme = $superblog->settings['theme'] ?? null;

        if (self::name($theme) !== null) {
            return $theme;
        }

        return self::forTemplate($superblog->template) ?? self::NAMES[0];
    }

    /**
     * A template's own theme, read from config/templates.php by immutable seed key, or null when it has none. It draws the
     * template's thumbnail (grey without one), starts a new magazine's theme and stands in while a magazine
     * has no saved theme. No template or an unknown key gives null instead of breaking.
     * Goes through name(), so a theme that is later removed from NAMES also gives null instead of reaching
     * data-theme.
     */
    public static function forTemplate(?Template $template): ?string
    {
        if ($template === null) {
            return null;
        }

        $entry = config('templates.list', [])[(string) $template->seed_key] ?? [];

        return self::name($entry['theme'] ?? null);
    }

    /**
     * CSS custom properties for the style attribute, e.g. "--paper: #f8f7f2; --primary: #1b4b37;".
     * Invalid values are skipped (and logged) so a bad setting never breaks a public page.
     */
    public static function cssVariables(string|array|null $theme): string
    {
        if (! is_array($theme)) {
            return '';
        }

        $variables = [];

        foreach ($theme as $key => $value) {
            if ($key === 'name') {
                continue;
            }

            $css = self::cssValue($key, $value);

            if ($css === null) {
                Log::warning('Ignored invalid theme value.', ['key' => $key, 'value' => $value]);

                continue;
            }

            $variables[] = "--{$key}: {$css};";
        }

        return implode(' ', $variables);
    }

    private static function cssValue(int|string $key, mixed $value): ?string
    {
        if (! is_string($value)) {
            return null;
        }

        // \z instead of $ so a trailing newline cannot slip through.
        if (in_array($key, self::COLOR_KEYS, true)) {
            return preg_match('/^#[0-9a-fA-F]{6}\z/', $value) ? $value : null;
        }

        if (in_array($key, self::FONT_KEYS, true)) {
            return isset(self::FONTS[$value]) ? "'{$value}', ".self::FONTS[$value] : null;
        }

        return null;
    }
}
