<?php

namespace App\Services;

use App\Contracts\StockPhotoProvider;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use Throwable;

/** Pixabay photo search (pixabay.com/api/docs). Free to use; photos must be downloaded, not hotlinked. */
class PixabayStockPhotoProvider implements StockPhotoProvider
{
    public function name(): string
    {
        return 'Pixabay';
    }

    public function search(string $query, string $locale): array
    {
        $apiKey = config('services.stock_photos.pixabay.api_key');
        if (! is_string($apiKey) || trim($apiKey) === '') {
            return [];
        }

        try {
            $response = Http::acceptJson()
                ->connectTimeout(5)
                ->timeout((int) config('services.stock_photos.timeout', 8))
                ->get('https://pixabay.com/api/', [
                    'key' => $apiKey,
                    'q' => Str::limit($query, 100, ''),
                    'lang' => $locale === 'sv' ? 'sv' : 'en',
                    'image_type' => 'photo',
                    'orientation' => 'horizontal',
                    'safesearch' => 'true',
                    'per_page' => 5,
                ]);
        } catch (Throwable) {
            return [];
        }

        if (! $response->successful()) {
            // The key travels in the query string, so log the status only, never the URL.
            Log::warning('Pixabay photo search failed.', ['status' => $response->status()]);

            return [];
        }

        $photos = [];
        foreach ((array) $response->json('hits', []) as $hit) {
            if (! is_string($hit['largeImageURL'] ?? null) || ! is_string($hit['pageURL'] ?? null) || ! is_string($hit['user'] ?? null)) {
                continue;
            }

            $photos[] = [
                'download_url' => $hit['largeImageURL'],
                'page_url' => $hit['pageURL'],
                'credit_name' => $hit['user'],
                'credit_url' => isset($hit['user_id']) ? 'https://pixabay.com/users/'.rawurlencode($hit['user']).'-'.(int) $hit['user_id'].'/' : $hit['pageURL'],
                // Pixabay has no description, only a long, repetitive tag list: the first three different tags describe the
                // photo well enough and keep the alt text short (decided 14 December 2026).
                'alt' => is_string($hit['tags'] ?? null) ? $this->firstTags($hit['tags']) : '',
            ];
        }

        return $photos;
    }

    private function firstTags(string $tags): string
    {
        $unique = collect(explode(',', $tags))
            ->map(fn (string $tag): string => trim($tag))
            ->filter()
            ->unique(fn (string $tag): string => mb_strtolower($tag))
            ->take(3)
            ->implode(', ');

        return Str::ucfirst($unique);
    }
}
