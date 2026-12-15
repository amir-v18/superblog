<?php

namespace App\Services;

use App\Contracts\ArticleImageProvider;
use App\Exceptions\ArticleImageException;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Throwable;

class GeminiArticleImageProvider implements ArticleImageProvider
{
    public function generate(string $prompt): string
    {
        $config = config('services.article_images.providers.gemini', []);
        $apiKey = $config['api_key'] ?? null;
        if (! is_string($apiKey) || trim($apiKey) === '') {
            throw ArticleImageException::notConfigured();
        }

        $model = rawurlencode((string) ($config['model'] ?? 'gemini-2.5-flash-image'));

        try {
            $response = Http::withHeaders(['x-goog-api-key' => $apiKey])
                ->acceptJson()
                ->connectTimeout(10)
                ->timeout((int) ($config['timeout'] ?? 55))
                ->post("https://generativelanguage.googleapis.com/v1beta/models/{$model}:generateContent", [
                    'contents' => [['role' => 'user', 'parts' => [['text' => $prompt]]]],
                    'generationConfig' => [
                        'responseModalities' => ['IMAGE'],
                        'imageConfig' => ['aspectRatio' => '3:2'],
                    ],
                ]);
        } catch (Throwable) {
            throw ArticleImageException::failed();
        }

        if (! $response->successful()) {
            // Status and the provider's own reason only: never the key or the article text.
            Log::warning('Gemini image generation failed.', ['status' => $response->status(), 'error' => $response->json('error.message')]);
        }
        if ($response->status() === 404) {
            throw ArticleImageException::modelMissing('GEMINI_IMAGE_MODEL');
        }

        $invalidKey = $response->status() === 400 && str_contains($response->body(), 'API_KEY_INVALID');
        if (in_array($response->status(), [401, 403, 429], true) || $invalidKey) {
            throw ArticleImageException::unavailable();
        }
        if (! $response->successful()) {
            throw ArticleImageException::failed();
        }

        $parts = $response->json('candidates.0.content.parts');
        foreach (is_array($parts) ? $parts : [] as $part) {
            $data = is_array($part) ? ($part['inlineData']['data'] ?? $part['inline_data']['data'] ?? null) : null;
            $bytes = is_string($data) ? base64_decode($data, true) : false;
            if (is_string($bytes) && $bytes !== '') {
                return $bytes;
            }
        }

        if ($response->json('promptFeedback.blockReason') || $response->json('candidates.0.finishReason') === 'SAFETY') {
            throw ArticleImageException::declined();
        }

        throw ArticleImageException::failed();
    }
}
