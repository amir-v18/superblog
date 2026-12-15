<?php

namespace App\Services;

use App\Contracts\StockPhotoProvider;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Throwable;

/** Pexels photo search (pexels.com/api). Free to use; the API guidelines ask for a credit to the photographer and Pexels. */
class PexelsStockPhotoProvider implements StockPhotoProvider
{
    public function name(): string
    {
        return 'Pexels';
    }

    public function search(string $query, string $locale): array
    {
        $apiKey = config('services.stock_photos.pexels.api_key');
        if (! is_string($apiKey) || trim($apiKey) === '') {
            return [];
        }

        try {
            $response = Http::withHeaders(['Authorization' => $apiKey])
                ->acceptJson()
                ->connectTimeout(5)
                ->timeout((int) config('services.stock_photos.timeout', 8))
                ->get('https://api.pexels.com/v1/search', [
                    'query' => $query,
                    'orientation' => 'landscape',
                    'per_page' => 5,
                    'locale' => $locale === 'sv' ? 'sv-SE' : 'en-US',
                ]);
        } catch (Throwable) {
            return [];
        }

        if (! $response->successful()) {
            Log::warning('Pexels photo search failed.', ['status' => $response->status()]);

            return [];
        }

        $photos = [];
        foreach ((array) $response->json('photos', []) as $photo) {
            $download = $photo['src']['large2x'] ?? $photo['src']['large'] ?? null;
            if (! is_string($download) || ! is_string($photo['url'] ?? null) || ! is_string($photo['photographer'] ?? null)) {
                continue;
            }

            $photos[] = [
                'download_url' => $download,
                'page_url' => $photo['url'],
                'credit_name' => $photo['photographer'],
                'credit_url' => is_string($photo['photographer_url'] ?? null) ? $photo['photographer_url'] : $photo['url'],
                'alt' => is_string($photo['alt'] ?? null) ? $photo['alt'] : '',
            ];
        }

        return $photos;
    }
}
