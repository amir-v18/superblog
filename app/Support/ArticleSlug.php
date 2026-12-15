<?php

namespace App\Support;

use App\Models\Article;
use App\Models\Superblog;
use Illuminate\Support\Str;

/**
 * An article's URL slug is always made from its title (decided 3 December 2026); staff never type it.
 * It is unique within the magazine, also against other articles' live published_slug, so a later
 * publication cannot collide with an address that is already public.
 */
class ArticleSlug
{
    public static function forTitle(Superblog $superblog, string $title, ?Article $ignore = null, string $fallback = 'artikel'): string
    {
        $base = rtrim(mb_substr(Str::slug($title) ?: $fallback, 0, 240), '-') ?: $fallback;
        $slug = $base;
        $suffix = 2;

        while (self::taken($superblog, $slug, $ignore)) {
            $ending = '-'.$suffix++;
            $slug = rtrim(mb_substr($base, 0, 255 - strlen($ending)), '-').$ending;
        }

        return $slug;
    }

    private static function taken(Superblog $superblog, string $slug, ?Article $ignore): bool
    {
        // Pages count too: their slugs share the magazine's unique index.
        return $superblog->articlesAndPages()
            ->where(fn ($query) => $query->where('slug', $slug)->orWhere('published_slug', $slug))
            ->when($ignore !== null, fn ($query) => $query->whereKeyNot($ignore->getKey()))
            ->exists();
    }
}
