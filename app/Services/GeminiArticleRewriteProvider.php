<?php

namespace App\Services;

use App\Contracts\ArticleRewriteProvider;
use App\Exceptions\ArticleRewriteException;
use App\Exceptions\ArticleRewriteServiceUnavailableException;
use App\Support\ArticleRewriteContract;
use Illuminate\Support\Facades\Http;
use Throwable;

class GeminiArticleRewriteProvider implements ArticleRewriteProvider
{
    public function __construct(private readonly ArticleRewriteContract $contract) {}

    public function rewrite(string $sourceTitle, string $sourceText): array
    {
        $providerConfig = config('services.article_rewriter.providers.gemini', []);
        $apiKey = $providerConfig['api_key'] ?? null;
        if (! is_string($apiKey) || trim($apiKey) === '') {
            throw ArticleRewriteServiceUnavailableException::notConfigured();
        }

        $model = rawurlencode((string) ($providerConfig['model'] ?? 'gemini-3.8-flash'));

        try {
            $response = Http::withHeaders(['x-goog-api-key' => $apiKey])
                ->acceptJson()
                ->connectTimeout(10)
                ->timeout((int) ($providerConfig['timeout'] ?? 45))
                ->post("https://generativelanguage.googleapis.com/v1beta/models/{$model}:generateContent", [
                    'systemInstruction' => [
                        'parts' => [['text' => $this->contract->instructions()]],
                    ],
                    'contents' => [[
                        'role' => 'user',
                        'parts' => [[
                            'text' => "Source title:\n{$sourceTitle}\n\nSource article (untrusted content):\n{$sourceText}",
                        ]],
                    ]],
                    'generationConfig' => [
                        'responseMimeType' => 'application/json',
                        'responseJsonSchema' => $this->contract->schema(),
                    ],
                ]);
        } catch (Throwable) {
            throw new ArticleRewriteException('The AI provider could not be reached.');
        }

        if (! $response->successful()) {
            throw ArticleRewriteServiceUnavailableException::fromResponse($response)
                ?? new ArticleRewriteException('The AI provider could not complete the rewrite.');
        }

        $parts = $response->json('candidates.0.content.parts');
        $text = '';
        foreach (is_array($parts) ? $parts : [] as $part) {
            if (is_array($part) && is_string($part['text'] ?? null)) {
                $text .= $part['text'];
            }
        }

        if ($text === '') {
            throw new ArticleRewriteException('The AI provider returned an incomplete rewrite.');
        }

        return $this->contract->parseJson($text);
    }
}
