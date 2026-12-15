<?php

namespace Tests\Feature\Admin;

use App\Contracts\ArticleRewriteProvider;
use App\Exceptions\ArticleRewriteException;
use App\Services\AnthropicArticleRewriteProvider;
use App\Services\ArticleRewriteService;
use App\Services\GeminiArticleRewriteProvider;
use App\Services\OpenAiArticleRewriteProvider;
use App\Support\ArticleRewriteContract;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Factory as HttpFactory;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class ArticleRewriteProviderAdaptersTest extends TestCase
{
    public function test_anthropic_adapter_uses_the_shared_prompt_and_structured_tool_schema(): void
    {
        $this->configure('anthropic');
        Http::fake([
            'api.anthropic.com/v1/messages' => Http::response([
                'content' => [[
                    'type' => 'tool_use',
                    'name' => 'superblog_article_rewrite',
                    'input' => $this->rewritePayload(),
                ]],
            ]),
        ]);

        $result = app(AnthropicArticleRewriteProvider::class)->rewrite('Source title', 'Source facts');

        $this->assertSame($this->rewritePayload(), $result);
        Http::assertSent(fn (Request $request): bool => $request->url() === 'https://api.anthropic.com/v1/messages'
            && $request->hasHeader('x-api-key', 'anthropic-test-key')
            && $request->hasHeader('anthropic-version', '2023-06-01')
            && $request->data()['model'] === 'test-anthropic-model'
            && $request->data()['system'] === app(ArticleRewriteContract::class)->instructions()
            && $request->data()['messages'][0]['content'] === "Source title:\nSource title\n\nSource article (untrusted content):\nSource facts"
            && $request->data()['tools'][0]['input_schema'] === app(ArticleRewriteContract::class)->schema()
            && $request->data()['tool_choice'] === ['type' => 'tool', 'name' => 'superblog_article_rewrite']);
    }

    public function test_gemini_adapter_uses_the_shared_prompt_and_json_schema(): void
    {
        $this->configure('gemini');
        Http::fake([
            'generativelanguage.googleapis.com/v1beta/models/test-gemini-model:generateContent' => Http::response([
                'candidates' => [[
                    'content' => ['parts' => [['text' => json_encode($this->rewritePayload(), JSON_THROW_ON_ERROR)]], 'role' => 'model'],
                ]],
            ]),
        ]);

        $result = app(GeminiArticleRewriteProvider::class)->rewrite('Source title', 'Source facts');

        $this->assertSame($this->rewritePayload(), $result);
        Http::assertSent(fn (Request $request): bool => $request->url() === 'https://generativelanguage.googleapis.com/v1beta/models/test-gemini-model:generateContent'
            && $request->hasHeader('x-goog-api-key', 'gemini-test-key')
            && $request->data()['systemInstruction']['parts'][0]['text'] === app(ArticleRewriteContract::class)->instructions()
            && $request->data()['contents'][0]['parts'][0]['text'] === "Source title:\nSource title\n\nSource article (untrusted content):\nSource facts"
            && $request->data()['generationConfig']['responseMimeType'] === 'application/json'
            && $request->data()['generationConfig']['responseJsonSchema'] === app(ArticleRewriteContract::class)->schema());
    }

    public function test_provider_responses_with_incomplete_output_are_rejected_consistently(): void
    {
        $incomplete = ['title' => 'Missing the rest'];

        foreach ([
            ['openai', OpenAiArticleRewriteProvider::class, 'https://api.openai.com/v1/responses', [
                'output' => [['type' => 'message', 'content' => [['type' => 'output_text', 'text' => json_encode($incomplete, JSON_THROW_ON_ERROR)]]]],
            ]],
            ['anthropic', AnthropicArticleRewriteProvider::class, 'https://api.anthropic.com/v1/messages', [
                'content' => [['type' => 'tool_use', 'name' => 'superblog_article_rewrite', 'input' => $incomplete]],
            ]],
            ['gemini', GeminiArticleRewriteProvider::class, 'https://generativelanguage.googleapis.com/v1beta/models/test-gemini-model:generateContent', [
                'candidates' => [['content' => ['parts' => [['text' => json_encode($incomplete, JSON_THROW_ON_ERROR)]]]]],
            ]],
        ] as [$provider, $class, $url, $response]) {
            $this->configure($provider);
            Http::fake([$url => Http::response($response)]);

            try {
                app($class)->rewrite('Source', 'Source facts');
                $this->fail("{$provider} accepted an incomplete rewrite.");
            } catch (ArticleRewriteException $exception) {
                $this->assertSame('The AI provider returned an incomplete rewrite.', $exception->getMessage());
            }
        }
    }

    public function test_api_errors_and_timeouts_are_sanitized_for_each_provider(): void
    {
        foreach ([
            ['openai', OpenAiArticleRewriteProvider::class],
            ['anthropic', AnthropicArticleRewriteProvider::class],
            ['gemini', GeminiArticleRewriteProvider::class],
        ] as [$provider, $class]) {
            $this->configure($provider);
            Http::swap(new HttpFactory);
            Http::fake(['*' => Http::response(['error' => ['message' => 'secret provider details']], 503)]);

            try {
                app($class)->rewrite('Source', 'Source facts');
                $this->fail("{$provider} accepted an API error.");
            } catch (ArticleRewriteException $exception) {
                $this->assertSame('The AI provider could not complete the rewrite.', $exception->getMessage(), $provider.' API error was handled as a connection failure.');
                $this->assertStringNotContainsString('test-key', $exception->getMessage());
            }

            Http::swap(new HttpFactory);
            Http::fake(fn () => throw new ConnectionException('timeout with secret test-key'));
            try {
                app($class)->rewrite('Source', 'Source facts');
                $this->fail("{$provider} accepted a timeout.");
            } catch (ArticleRewriteException $exception) {
                $this->assertSame('The AI provider could not be reached.', $exception->getMessage());
                $this->assertStringNotContainsString('test-key', $exception->getMessage());
            }
        }
    }

    public function test_provider_can_be_switched_by_configuration_without_changing_the_workflow(): void
    {
        foreach ([
            'openai' => OpenAiArticleRewriteProvider::class,
            'anthropic' => AnthropicArticleRewriteProvider::class,
            'gemini' => GeminiArticleRewriteProvider::class,
        ] as $provider => $class) {
            config()->set('services.article_rewriter.provider', $provider);
            $this->assertInstanceOf($class, app(ArticleRewriteProvider::class));
        }
    }

    public function test_each_provider_returns_output_accepted_by_the_existing_article_rewrite_workflow(): void
    {
        Http::fake([
            'api.openai.com/v1/responses' => Http::response([
                'output' => [['type' => 'message', 'content' => [['type' => 'output_text', 'text' => json_encode($this->rewritePayload(), JSON_THROW_ON_ERROR)]]]],
            ]),
            'api.anthropic.com/v1/messages' => Http::response([
                'content' => [['type' => 'tool_use', 'name' => 'superblog_article_rewrite', 'input' => $this->rewritePayload()]],
            ]),
            'generativelanguage.googleapis.com/v1beta/models/test-gemini-model:generateContent' => Http::response([
                'candidates' => [['content' => ['parts' => [['text' => json_encode($this->rewritePayload(), JSON_THROW_ON_ERROR)]]]]],
            ]),
        ]);

        foreach (['openai', 'anthropic', 'gemini'] as $provider) {
            $this->configure($provider);
            $result = app(ArticleRewriteService::class)->rewrite('Source', '<p>Source facts.</p>');

            $this->assertSame('Rewritten title', $result['title']);
            $this->assertSame(1, $result['document']['version']);
            $this->assertSame('introduction', $result['document']['blocks'][0]['type']);
            $this->assertSame('A faithful introduction.', $result['document']['blocks'][0]['runs'][0]['text']);
            $this->assertSame('Details', $result['document']['blocks'][1]['runs'][0]['text']);
        }
    }

    private function configure(string $provider): void
    {
        config()->set('services.article_rewriter.providers.'.$provider, [
            'api_key' => $provider.'-test-key',
            'model' => $provider === 'gemini' ? 'test-gemini-model' : 'test-'.$provider.'-model',
            'timeout' => 31,
        ]);
        config()->set('services.article_rewriter.provider', $provider);
    }

    /** @return array{title: string, introduction: string, sections: list<array<string, mixed>>} */
    private function rewritePayload(): array
    {
        return [
            'title' => 'Rewritten title',
            'introduction' => 'A faithful introduction.',
            'meta_title' => 'Rewritten search title',
            'meta_description' => 'A short search description of the rewritten article.',
            'image_keywords' => 'space telescope night sky',
            'sections' => [[
                'heading' => 'Details',
                'paragraphs' => ['Source details.'],
                'bullet_items' => [],
                'numbered_items' => [],
                'subsections' => [],
            ]],
        ];
    }
}
