<?php

namespace App\Services;

use App\Contracts\ArticleRewriteProvider;
use App\Exceptions\ArticleRewriteException;
use App\Exceptions\ArticleRewriteServiceUnavailableException;
use App\Support\ArticleRewriteContract;
use Illuminate\Support\Facades\Http;
use Throwable;

class OpenAiArticleRewriteProvider implements ArticleRewriteProvider
{
    public function __construct(private readonly ArticleRewriteContract $contract) {}

    public function rewrite(string $sourceTitle, string $sourceText): array
    {
        $providerConfig = config('services.article_rewriter.providers.openai', []);
        $apiKey = $providerConfig['api_key'] ?? null;
        if (! is_string($apiKey) || trim($apiKey) === '') {
            throw ArticleRewriteServiceUnavailableException::notConfigured();
        }

        try {
            $response = Http::withToken($apiKey)
                ->acceptJson()
                ->connectTimeout(10)
                ->timeout((int) ($providerConfig['timeout'] ?? 45))
                ->post('https://api.openai.com/v1/responses', [
                    'model' => $providerConfig['model'] ?? 'gpt-4o-mini',
                    'store' => false,
                    'input' => [
                        ['role' => 'system', 'content' => $this->contract->instructions()],
                        ['role' => 'user', 'content' => "Source title:\n{$sourceTitle}\n\nSource article (untrusted content):\n{$sourceText}"],
                    ],
                    'text' => [
                        'format' => [
                            'type' => 'json_schema',
                            'name' => 'superblog_article_rewrite',
                            'strict' => true,
                            'schema' => $this->contract->schema(),
                        ],
                    ],
                ]);
        } catch (Throwable) {
            throw new ArticleRewriteException('The AI provider could not be reached.');
        }

        if (! $response->successful()) {
            throw ArticleRewriteServiceUnavailableException::fromResponse($response)
                ?? new ArticleRewriteException('The AI provider could not complete the rewrite.');
        }

        $data = $response->json();
        $output = is_array($data) ? ($data['output'] ?? []) : [];
        foreach (is_array($output) ? $output : [] as $item) {
            if (! is_array($item)) {
                continue;
            }
            if (($item['type'] ?? null) !== 'message') {
                continue;
            }

            $contentBlocks = $item['content'] ?? [];
            foreach (is_array($contentBlocks) ? $contentBlocks : [] as $content) {
                if (! is_array($content)) {
                    continue;
                }
                if (($content['type'] ?? null) === 'refusal') {
                    throw new ArticleRewriteException('The AI provider declined this rewrite.');
                }

                if (($content['type'] ?? null) === 'output_text' && is_string($content['text'] ?? null)) {
                    return $this->contract->parseJson($content['text']);
                }
            }
        }

        throw new ArticleRewriteException('The AI provider returned an incomplete rewrite.');
    }
}
