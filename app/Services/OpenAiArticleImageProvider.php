<?php

namespace App\Services;

use App\Contracts\ArticleImageProvider;
use App\Exceptions\ArticleImageException;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Throwable;

class OpenAiArticleImageProvider implements ArticleImageProvider
{
    public function generate(string $prompt): string
    {
        $config = config('services.article_images.providers.openai', []);
        $apiKey = $config['api_key'] ?? null;
        if (! is_string($apiKey) || trim($apiKey) === '') {
            throw ArticleImageException::notConfigured();
        }

        try {
            $response = Http::withToken($apiKey)
                ->acceptJson()
                ->connectTimeout(10)
                ->timeout((int) ($config['timeout'] ?? 55))
                ->post('https://api.openai.com/v1/images/generations', [
                    'model' => $config['model'] ?? 'gpt-image-2',
                    'prompt' => $prompt,
                    'n' => 1,
                    'size' => '1536x1024',
                    'quality' => $config['quality'] ?? 'medium',
                    'output_format' => 'jpeg',
                    'output_compression' => 85,
                    'moderation' => 'auto',
                ]);
        } catch (Throwable) {
            throw ArticleImageException::failed();
        }

        if (! $response->successful()) {
            // Status and the provider's own reason only: never the key or the article text.
            Log::warning('OpenAI image generation failed.', ['status' => $response->status(), 'error' => $response->json('error.message')]);
        }
        if (in_array($response->status(), [400, 404], true) && $response->json('error.param') === 'model') {
            throw ArticleImageException::modelMissing('OPENAI_IMAGE_MODEL');
        }
        if (in_array($response->status(), [401, 403, 429], true)) {
            throw ArticleImageException::unavailable();
        }
        if ($response->status() === 400 && str_contains($response->body(), 'moderation')) {
            throw ArticleImageException::declined();
        }

        $encoded = $response->successful() ? $response->json('data.0.b64_json') : null;
        $bytes = is_string($encoded) ? base64_decode($encoded, true) : false;
        if (! is_string($bytes) || $bytes === '') {
            throw ArticleImageException::failed();
        }

        return $bytes;
    }
}
