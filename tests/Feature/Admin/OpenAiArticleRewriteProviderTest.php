<?php

namespace Tests\Feature\Admin;

use App\Exceptions\ArticleRewriteException;
use App\Services\OpenAiArticleRewriteProvider;
use App\Support\ArticleRewriteContract;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class OpenAiArticleRewriteProviderTest extends TestCase
{
    public function test_openai_adapter_uses_the_shared_strict_json_contract(): void
    {
        config()->set('services.article_rewriter.providers.openai.api_key', 'test-key');
        config()->set('services.article_rewriter.providers.openai.model', 'test-model');
        Http::fake([
            'api.openai.com/v1/responses' => Http::response([
                'output' => [[
                    'type' => 'message',
                    'content' => [[
                        'type' => 'output_text',
                        'text' => json_encode(['title' => 'Rewritten', 'introduction' => 'Intro', 'sections' => []], JSON_THROW_ON_ERROR),
                    ]],
                ]],
            ]),
        ]);

        $result = app(OpenAiArticleRewriteProvider::class)->rewrite('Source', 'Source text');

        $this->assertSame('Rewritten', $result['title']);
        Http::assertSent(fn (Request $request): bool => $request->url() === 'https://api.openai.com/v1/responses'
            && $request->hasHeader('Authorization', 'Bearer test-key')
            && $request->data()['model'] === 'test-model'
            && $request->data()['store'] === false
            && $request->data()['text']['format']['type'] === 'json_schema'
            && $request->data()['text']['format']['strict'] === true
            && $request->data()['text']['format']['schema'] === app(ArticleRewriteContract::class)->schema());
    }

    public function test_missing_api_key_fails_without_making_a_request(): void
    {
        config()->set('services.article_rewriter.providers.openai.api_key', null);
        Http::fake();

        try {
            app(OpenAiArticleRewriteProvider::class)->rewrite('Source', 'Source text');
            $this->fail('An unconfigured provider should not make a network request.');
        } catch (ArticleRewriteException $exception) {
            $this->assertSame('AI rewriting is not configured.', $exception->getMessage());
        }

        Http::assertNothingSent();
    }
}
