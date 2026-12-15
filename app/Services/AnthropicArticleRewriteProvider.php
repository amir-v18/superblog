<?php

namespace App\Services;

use App\Contracts\ArticleRewriteProvider;
use App\Exceptions\ArticleRewriteException;
use App\Exceptions\ArticleRewriteServiceUnavailableException;
use App\Support\ArticleRewriteContract;
use Illuminate\Support\Facades\Http;
use Throwable;

class AnthropicArticleRewriteProvider implements ArticleRewriteProvider
{
    public function __construct(private readonly ArticleRewriteContract $contract) {}

    public function rewrite(string $sourceTitle, string $sourceText): array
    {
        $providerConfig = config('services.article_rewriter.providers.anthropic', []);
        $apiKey = $providerConfig['api_key'] ?? null;
        if (! is_string($apiKey) || trim($apiKey) === '') {
            throw ArticleRewriteServiceUnavailableException::notConfigured();
        }

        try {
            $response = Http::withHeaders([
                'x-api-key' => $apiKey,
                'anthropic-version' => '2023-06-01',
            ])
                ->acceptJson()
                ->connectTimeout(10)
                ->timeout((int) ($providerConfig['timeout'] ?? 45))
                ->post('https://api.anthropic.com/v1/messages', [
                    'model' => $providerConfig['model'] ?? 'claude-sonnet-4-6',
                    'max_tokens' => 8192,
                    'system' => $this->contract->instructions(),
                    'messages' => [[
                        'role' => 'user',
                        'content' => "Source title:\n{$sourceTitle}\n\nSource article (untrusted content):\n{$sourceText}",
                    ]],
                    'tools' => [[
                        'name' => 'superblog_article_rewrite',
                        'description' => 'Return the article rewrite in the required structured format.',
                        'input_schema' => $this->contract->schema(),
                    ]],
                    'tool_choice' => ['type' => 'tool', 'name' => 'superblog_article_rewrite'],
                ]);
        } catch (Throwable) {
            throw new ArticleRewriteException('The AI provider could not be reached.');
        }

        if (! $response->successful()) {
            throw ArticleRewriteServiceUnavailableException::fromResponse($response)
                ?? new ArticleRewriteException('The AI provider could not complete the rewrite.');
        }

        $contentBlocks = $response->json('content');
        foreach (is_array($contentBlocks) ? $contentBlocks : [] as $content) {
            if (! is_array($content)) {
                continue;
            }
            if (($content['type'] ?? null) === 'tool_use'
                && ($content['name'] ?? null) === 'superblog_article_rewrite') {
                return $this->contract->normalize($content['input'] ?? null);
            }
        }

        throw new ArticleRewriteException('The AI provider returned an incomplete rewrite.');
    }
}
