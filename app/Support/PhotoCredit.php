<?php

namespace App\Support;

use App\Models\Media;

/**
 * The credit line under a royalty-free photo: "Foto: Pexels" or "Foto: Pixabay", plain text without links
 * (decided 10 December 2026). The photographer and addresses stay stored on the Media row.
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

        return '<small data-photo-credit>Foto: '.e($source).'</small>';
    }
}
