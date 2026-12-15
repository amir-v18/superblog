<?php

namespace App\Services;

use App\Contracts\StockPhotoProvider;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use Throwable;

/**
 * Finds a royalty-free photo for an article (decided 10 December 2026): Pexels first, then Pixabay. The first
 * photo that downloads and decodes wins. Returns null when no service has a key or nothing usable is found, so the
 * caller can fall back to an AI illustration.
 */
class StockPhotoService
{
    private const MAX_DOWNLOAD_BYTES = 20_971_520;

    /**
     * The whole search, every service and download included, stops after this many seconds, so the image job
     * (75 s) still has time for the AI illustration (55 s) when no photo is found.
     */
    public const BUDGET_SECONDS = 15;

    /** Photos are only downloaded from the services' own hosts. */
    private const DOWNLOAD_HOSTS = ['pexels.com', 'pixabay.com'];

    /** @param  list<StockPhotoProvider>  $providers  in search order */
    public function __construct(
        private readonly array $providers,
        private readonly ArticleImageService $images,
    ) {}

    /**
     * @return array{contents: string, mime_type: string, extension: string, alt_text: string, ai_generated: false, source_name: string, source_url: string, credit_name: string, credit_url: string}|null
     */
    public function find(string $query, string $locale, string $title): ?array
    {
        $query = trim(preg_replace('/\s+/u', ' ', $query) ?? '');
        if ($query === '') {
            return null;
        }

        $deadline = microtime(true) + self::BUDGET_SECONDS;

        foreach ($this->providers as $provider) {
            if (microtime(true) >= $deadline) {
                return null;
            }

            foreach (array_slice($provider->search($query, $locale), 0, 2) as $photo) {
                $remaining = (int) floor($deadline - microtime(true));
                if ($remaining < 2) {
                    return null;
                }

                $contents = $this->download($photo['download_url'], $remaining);
                if ($contents === null) {
                    continue;
                }

                try {
                    $jpeg = $this->images->toJpeg($contents);
                } catch (Throwable) {
                    continue;
                }

                return [
                    'contents' => $jpeg,
                    'mime_type' => 'image/jpeg',
                    'extension' => 'jpg',
                    'alt_text' => ArticleImageService::shortAltText(trim($photo['alt']) !== '' ? $photo['alt'] : $title),
                    'ai_generated' => false,
                    'source_name' => $provider->name(),
                    'source_url' => $this->httpUrl($photo['page_url']),
                    'credit_name' => Str::limit(trim($photo['credit_name']), 255, ''),
                    'credit_url' => $this->httpUrl($photo['credit_url']),
                ];
            }
        }

        return null;
    }

    private function download(string $url, int $timeout): ?string
    {
        $host = strtolower((string) parse_url($url, PHP_URL_HOST));
        $allowed = collect(self::DOWNLOAD_HOSTS)->contains(fn (string $domain): bool => $host === $domain || str_ends_with($host, '.'.$domain));
        if (parse_url($url, PHP_URL_SCHEME) !== 'https' || ! $allowed) {
            return null;
        }

        try {
            $response = Http::connectTimeout(5)->timeout(min($timeout, (int) config('services.stock_photos.timeout', 8)))->withOptions(['allow_redirects' => false])->get($url);
        } catch (Throwable) {
            return null;
        }

        $body = $response->successful() ? $response->body() : '';

        return $body !== '' && strlen($body) <= self::MAX_DOWNLOAD_BYTES ? $body : null;
    }

    /** Only http(s) links reach the credit line; anything else becomes the empty string (shown without a link). */
    private function httpUrl(string $url): string
    {
        return in_array(parse_url($url, PHP_URL_SCHEME), ['http', 'https'], true) && strlen($url) <= 2048 ? $url : '';
    }
}
