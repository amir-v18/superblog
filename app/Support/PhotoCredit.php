<?php

namespace App\Support;

use App\Models\Media;

/**
 * The credit line under a royalty-free photo: "Foto: Pexels" or "Foto: Pixabay", where the service name links to the
 * photo's page (the services' API terms ask for a link; decided 15 December 2026, kept minimal). The link opens in a
 * new tab and is nofollow, so it passes no SEO weight. A stored address outside the service's own site is never
 * linked; the service's front page is used instead. The photographer stays stored on the Media row.
 */
class PhotoCredit
{
    /** @param  Media|array<string, mixed>|null  $image  a Media row or a snapshot/page image array */
    public static function html(Media|array|null $image): string
    {
        $value = fn (string $key): string => trim((string) (is_array($image) ? ($image[$key] ?? '') : ($image?->{$key} ?? '')));
        $source = $value('source_name');
        if (! in_array($source, Media::PHOTO_SOURCES, true)) {
            return '';
        }

        $home = $source === 'Pexels' ? 'https://www.pexels.com' : 'https://pixabay.com';
        $url = $value('source_url');
        $host = strtolower((string) parse_url($url, PHP_URL_HOST));
        $domain = strtolower($source).'.com';
        if (parse_url($url, PHP_URL_SCHEME) !== 'https' || ($host !== $domain && ! str_ends_with($host, '.'.$domain))) {
            $url = $home;
        }

        return '<small data-photo-credit>Foto: <a href="'.e($url).'" target="_blank" rel="nofollow noopener">'.e($source).'</a></small>';
    }
}
