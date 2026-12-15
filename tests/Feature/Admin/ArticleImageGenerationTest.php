<?php

namespace Tests\Feature\Admin;

use App\Contracts\ArticleRewriteProvider;
use App\Jobs\GenerateArticleImage;
use App\Jobs\RewriteRssArticle;
use App\Models\Article;
use App\Models\Superblog;
use App\Models\Template;
use App\Models\User;
use App\Models\Warning;
use App\Services\ArticleImageService;
use App\Services\ArticleRewriteDispatcher;
use App\Services\ArticleRewriteService;
use App\Support\ArticleContentDocument;
use App\Support\ArticleWorkingFingerprint;
use App\Support\PhotoCredit;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Tests\Concerns\CreatesCustomerLinks;
use Tests\TestCase;

class ArticleImageGenerationTest extends TestCase
{
    use CreatesCustomerLinks, RefreshDatabase;

    private int $imageStatus = 200;

    /** @var list<array<string, mixed>> what the fake Pexels search returns */
    private array $pexelsPhotos = [];

    /** @var list<array<string, mixed>> what the fake Pixabay search returns */
    private array $pixabayHits = [];

    protected function setUp(): void
    {
        parent::setUp();
        Queue::fake();
        Storage::fake('article_media');
        config([
            'services.article_images.provider' => 'openai',
            'services.article_images.providers.openai.api_key' => 'test-key',
            // Real keys in a local .env must not reach the tests; each test sets the keys it needs.
            'services.stock_photos.pexels.api_key' => null,
            'services.stock_photos.pixabay.api_key' => null,
        ]);
        // One closure fake: a second Http::fake() would not replace it.
        Http::fake(function ($request) {
            $host = parse_url($request->url(), PHP_URL_HOST);

            return match (true) {
                $host === 'api.pexels.com' => Http::response(['photos' => $this->pexelsPhotos]),
                $request->url() !== 'https://pixabay.com/api/' && str_starts_with($request->url(), 'https://pixabay.com/api/') => Http::response(['hits' => $this->pixabayHits]),
                in_array($host, ['images.pexels.com', 'pixabay.com', 'cdn.example'], true) => Http::response($this->png(), 200, ['Content-Type' => 'image/png']),
                $this->imageStatus === 200 => Http::response(['data' => [['b64_json' => base64_encode($this->png())]]]),
                default => Http::response(['error' => ['message' => 'nope', 'param' => $this->imageStatus === 400 ? 'model' : null]], $this->imageStatus),
            };
        });
    }

    public function test_a_finished_rewrite_queues_an_illustration_that_lands_after_the_introduction(): void
    {
        [, $superblog, $article] = $this->rewrittenRssArticle();

        Queue::assertPushed(GenerateArticleImage::class);
        $this->assertSame('queued', $article->fresh()->ai_image_status);

        $this->runImageJob($article);

        $article->refresh()->load('image');
        $this->assertNull($article->ai_image_status);
        $this->assertTrue($article->image->ai_generated);
        $this->assertSame('image/jpeg', $article->image->mime_type);
        $this->assertSame('AI-genererad illustration: A rewritten title', $article->image->alt_text);
        Storage::disk('article_media')->assertExists($article->image->path);
        $this->assertSame('ready', $article->ai_status, 'The text stays ready and selectable.');

        $blocks = app(ArticleContentDocument::class)->readFrom($article)['blocks'];
        $this->assertSame('introduction', $blocks[0]['type']);
        $this->assertSame('image', $blocks[1]['type']);
        $this->assertSame((int) $article->image->getKey(), $blocks[1]['media_id']);

        Http::assertSent(fn ($request) => $request->url() === 'https://api.openai.com/v1/images/generations'
            && str_contains($request['prompt'], 'not photorealistic')
            && str_contains($request['prompt'], 'A rewritten title'));
    }

    public function test_a_rewritten_article_waits_for_its_image_before_it_can_be_published(): void
    {
        [$admin, $superblog, $article] = $this->rewrittenRssArticle();
        // The editor publishes by hand here; automatic publishing has its own tests below.
        $superblog->update(['auto_publish_rss' => false]);
        $this->actingAs($admin);

        $this->getJson(route('admin.superblogs.articles.ai-status', $superblog))
            ->assertJsonPath('articles.0.status', 'image')
            ->assertJsonPath('has_active', true);
        $this->get(route('admin.superblogs.edit', [$superblog, 'flik' => 'innehall']))->assertSee('Hämtar bild…');
        $this->post(route('admin.superblogs.articles.publish', [$superblog, $article]))->assertSessionHasErrors('ai');
        $this->assertSame('draft', $article->fresh()->status);

        $this->runImageJob($article);

        $this->getJson(route('admin.superblogs.articles.ai-status', $superblog))
            ->assertJsonPath('articles.0.status', 'ready')
            ->assertJsonPath('has_active', false);
        $this->post(route('admin.superblogs.articles.publish', [$superblog, $article]))->assertSessionHasNoErrors();
        $article->refresh();
        $this->assertSame('published', $article->status);
        $this->assertTrue($article->published_snapshot['image']['ai_generated']);
    }

    public function test_a_failed_image_or_an_own_image_does_not_hold_publishing(): void
    {
        [$admin, $superblog, $article] = $this->rewrittenRssArticle();
        $article->forceFill(['ai_image_status' => 'failed', 'ai_image_error' => 'Nope.'])->save();
        $this->actingAs($admin)->post(route('admin.superblogs.articles.publish', [$superblog, $article]))->assertSessionHasNoErrors();
        $this->assertSame('published', $article->fresh()->status);

        [, $superblog, $pending] = $this->rewrittenRssArticle();
        $pending->image()->create(['path' => 'articles/own.jpg', 'filename' => 'own.jpg', 'mime_type' => 'image/jpeg', 'alt_text' => 'Own photo']);
        $this->assertNull($pending->fresh()->ai_image_status, 'An own image replaces the pending automatic one.');
    }

    public function test_an_rss_article_publishes_itself_once_its_text_and_image_are_ready(): void
    {
        [, $superblog, $article] = $this->rewrittenRssArticle();
        $this->assertTrue($superblog->auto_publish_rss, 'On by default.');
        $this->assertSame('draft', $article->status, 'The text alone is not enough: the image comes first.');

        $this->runImageJob($article);

        $article->refresh();
        $this->assertSame('published', $article->status);
        $this->assertNotNull($article->published_at);
        $this->assertSame('A rewritten title', $article->published_snapshot['title']);
        $this->assertTrue($article->published_snapshot['image']['ai_generated']);
    }

    public function test_an_rss_article_stays_a_draft_when_automatic_publishing_is_off_or_its_image_failed(): void
    {
        [, $superblog, $article] = $this->rewrittenRssArticle();
        $superblog->update(['auto_publish_rss' => false]);
        $this->runImageJob($article);
        $this->assertSame('draft', $article->fresh()->status);
        $this->assertNotNull($article->fresh()->image, 'The image is still made.');

        $this->imageStatus = 403;
        [, , $failed] = $this->rewrittenRssArticle();
        $job = $this->imageJobFor($failed);
        try {
            $job->handle(app(ArticleImageService::class), app(ArticleContentDocument::class), app(ArticleWorkingFingerprint::class));
        } catch (\Throwable $exception) {
            $job->failed($exception);
        }
        $this->assertSame('failed', $failed->fresh()->ai_image_status);
        $this->assertSame('draft', $failed->fresh()->status, 'Without its image an editor decides.');
    }

    public function test_an_rss_article_that_already_has_an_image_publishes_right_after_its_rewrite(): void
    {
        [, $superblog] = $this->superblog();
        $source = $superblog->rssSources()->create(['name' => 'News', 'url' => 'https://news.example/'.Str::uuid(), 'is_active' => true]);
        $item = $source->rssItems()->create(['title' => 'Source title', 'url' => 'https://news.example/'.Str::uuid(), 'content' => 'Original facts.']);
        $article = $superblog->articles()->create([
            'rss_item_id' => $item->getKey(), 'title' => 'Source title', 'slug' => 'source-'.Str::uuid(),
            'content' => '<p>Original facts.</p>', 'source_type' => 'rss', 'status' => 'draft', 'is_selected_for_publication' => false,
        ]);
        $article->image()->create(['path' => 'articles/own.jpg', 'filename' => 'own.jpg', 'mime_type' => 'image/jpeg', 'alt_text' => 'Own photo']);
        app(ArticleRewriteDispatcher::class)->queue($article);
        $article->refresh();
        $this->mock(ArticleRewriteProvider::class)->shouldReceive('rewrite')->andReturn([
            'title' => 'A rewritten title',
            'introduction' => 'A faithful introduction that is long enough to be published as a teaser.',
            'sections' => [['heading' => 'A section', 'paragraphs' => ['Details.'], 'bullet_items' => [], 'numbered_items' => [], 'subsections' => []]],
        ]);

        (new RewriteRssArticle((int) $article->getKey(), (string) $article->ai_job_token, app(ArticleWorkingFingerprint::class)->for($article)))
            ->handle(app(ArticleRewriteService::class), app(ArticleContentDocument::class), app(ArticleWorkingFingerprint::class));

        $this->assertSame('published', $article->fresh()->status);
        Queue::assertNotPushed(GenerateArticleImage::class);
    }

    public function test_the_job_never_replaces_an_image_or_overwrites_an_edit_made_after_queueing(): void
    {
        [, , $article] = $this->rewrittenRssArticle();
        $article->forceFill(['title' => 'Edited by a person'])->save();

        $this->runImageJob($article);

        $this->assertNull($article->fresh()->ai_image_status);
        $this->assertNull($article->fresh()->image);
        $this->assertSame('Edited by a person', $article->fresh()->title);
        Http::assertNothingSent();

        [, , $withImage] = $this->rewrittenRssArticle();
        $withImage->image()->create(['path' => 'articles/own.jpg', 'filename' => 'own.jpg', 'mime_type' => 'image/jpeg', 'alt_text' => 'Own photo']);
        $this->runImageJob($withImage);

        $this->assertSame('Own photo', $withImage->fresh()->image->alt_text);
        $this->assertFalse($withImage->fresh()->image->ai_generated);
    }

    public function test_a_failed_illustration_warns_and_any_new_image_clears_the_warning(): void
    {
        $this->imageStatus = 403;
        [, , $article] = $this->rewrittenRssArticle();
        $job = $this->imageJobFor($article);

        try {
            $job->handle(app(ArticleImageService::class), app(ArticleContentDocument::class), app(ArticleWorkingFingerprint::class));
            $this->fail('The provider error should reach the queue for a retry.');
        } catch (\Throwable $exception) {
            $job->failed($exception);
        }

        $article->refresh();
        $this->assertSame('failed', $article->ai_image_status);
        $this->assertStringContainsString('nekade bildgenerering', $article->ai_image_error);
        $this->assertSame('ready', $article->ai_status);
        $this->assertDatabaseHas('warnings', ['type' => Warning::TYPE_AI_IMAGE_FAILED, 'article_id' => $article->id, 'resolved_at' => null]);

        $article->image()->create(['path' => 'articles/own.jpg', 'filename' => 'own.jpg', 'mime_type' => 'image/jpeg', 'alt_text' => 'Own photo']);

        $this->assertNull($article->fresh()->ai_image_status);
        $this->assertDatabaseMissing('warnings', ['type' => Warning::TYPE_AI_IMAGE_FAILED, 'article_id' => $article->id, 'resolved_at' => null]);
    }

    public function test_generate_button_returns_an_image_without_saving_anything(): void
    {
        [$admin, $superblog] = $this->superblog();

        $response = $this->actingAs($admin)->postJson(route('admin.superblogs.articles.generate-image', $superblog), [
            'title' => 'Hösten i skärgården',
            'introduction' => 'Färjorna går glesare.',
        ])->assertOk()->assertJsonPath('mime_type', 'image/jpeg')
            ->assertJsonPath('alt_text', 'AI-genererad illustration: Hösten i skärgården');

        $this->assertNotFalse(imagecreatefromstring(base64_decode($response->json('image'))));
        $this->assertDatabaseCount('media', 0);

        $this->postJson(route('admin.superblogs.articles.generate-image', $superblog), ['title' => ''])
            ->assertUnprocessable()->assertJsonValidationErrors('title');

        $this->imageStatus = 429;
        $this->postJson(route('admin.superblogs.articles.generate-image', $superblog), ['title' => 'Något'])
            ->assertUnprocessable()->assertJsonPath('message', fn (string $message) => str_contains($message, 'nekade bildgenerering'));

        $this->imageStatus = 400;
        $this->postJson(route('admin.superblogs.articles.generate-image', $superblog), ['title' => 'Något'])
            ->assertUnprocessable()->assertJsonPath('message', fn (string $message) => str_contains($message, 'OPENAI_IMAGE_MODEL'));

        $outsider = $this->user();
        $this->actingAs($outsider)->postJson(route('admin.superblogs.articles.generate-image', $superblog), ['title' => 'Något'])
            ->assertForbidden();
    }

    public function test_a_saved_generated_image_is_labelled_on_the_public_page(): void
    {
        [$admin, $superblog] = $this->superblog();

        $this->actingAs($admin)->post(route('admin.superblogs.articles.store', $superblog), [
            'title' => 'Illustrated story',
            'slug' => 'illustrated-story',
            'document' => json_encode(['version' => 1, 'blocks' => [
                ['id' => (string) Str::uuid(), 'type' => 'introduction', 'runs' => [['text' => 'An introduction that is long enough to be published as a teaser.']]],
                $this->customerProductLinkBlock(),
            ]], JSON_THROW_ON_ERROR),
            'links' => $this->customerLinks(),
            'image' => UploadedFile::fake()->image('ai-illustration.jpg', 1200, 800),
            'image_alt_text' => 'AI-genererad illustration: Illustrated story',
            'image_ai_generated' => '1',
        ])->assertRedirect();

        $article = Article::query()->where('slug', 'illustrated-story')->firstOrFail();
        $this->assertTrue($article->image->ai_generated);

        $this->post(route('admin.superblogs.articles.publish', [$superblog, $article]))->assertRedirect();
        $superblog->update(['status' => 'published']);

        $this->get(route('public.superblogs.articles.show', [$superblog, $article->fresh()]))
            ->assertOk()
            ->assertSee('AI-genererad bild');
    }

    public function test_the_job_uses_a_pexels_photo_with_its_credit_before_making_an_ai_image(): void
    {
        config(['services.stock_photos.pexels.api_key' => 'pexels-key', 'services.stock_photos.pixabay.api_key' => 'pixabay-key']);
        $this->pexelsPhotos = [$this->pexelsPhoto()];
        [, $superblog, $article] = $this->rewrittenRssArticle();
        $this->assertSame('autumn archipelago ferry', $article->image_search_query, 'The rewrite stores its English search words.');

        $this->runImageJob($article);

        $image = $article->fresh()->image;
        $this->assertFalse($image->ai_generated);
        $this->assertSame(['Pexels', 'https://www.pexels.com/photo/ferry-123/', 'Anna Berg', 'https://www.pexels.com/@anna'], [$image->source_name, $image->source_url, $image->credit_name, $image->credit_url]);
        $this->assertSame('A ferry in the archipelago', $image->alt_text);
        $this->assertSame('pexels-photo.jpg', $image->filename);
        Http::assertSent(fn ($request) => str_starts_with($request->url(), 'https://api.pexels.com/v1/search')
            && $request['query'] === 'autumn archipelago ferry' && $request['locale'] === 'en-US' && $request->header('Authorization') === ['pexels-key']);
        Http::assertNotSent(fn ($request) => str_contains($request->url(), 'openai.com') || str_contains($request->url(), 'pixabay.com/api'));

        // Published automatically, with the credit under the photo and no AI label.
        $this->assertSame('published', $article->fresh()->status);
        $superblog->update(['status' => 'published']);
        $this->get(route('public.superblogs.articles.show', [$superblog, $article->fresh()]))->assertOk()
            ->assertSee('<small data-photo-credit>Foto: <a href="https://www.pexels.com/photo/ferry-123/" target="_blank" rel="nofollow noopener">Pexels</a></small>', false)
            ->assertDontSee('Anna Berg')
            ->assertDontSee('AI-genererad bild');

        // An address outside the service's own site is never linked; the service's front page is used instead.
        $this->assertStringContainsString('href="https://www.pexels.com"', PhotoCredit::html(['source_name' => 'Pexels', 'source_url' => 'https://evil.example/pexels.com']));
        $this->assertStringContainsString('href="https://pixabay.com"', PhotoCredit::html(['source_name' => 'Pixabay', 'source_url' => 'javascript:alert(1)']));
    }

    public function test_alt_texts_are_at_most_twelve_words(): void
    {
        $this->assertSame('AI-genererad illustration: En mycket lång rubrik som fortsätter med ord efter ord…',
            app(ArticleImageService::class)->altText('En mycket lång rubrik som fortsätter med ord efter ord efter ord efter ord'));
        $this->assertSame('A ferry in the archipelago', ArticleImageService::shortAltText("  A ferry  in the\narchipelago "));
    }

    public function test_pixabay_is_tried_when_pexels_finds_nothing_and_ai_when_neither_does(): void
    {
        config(['services.stock_photos.pexels.api_key' => 'pexels-key', 'services.stock_photos.pixabay.api_key' => 'pixabay-key']);
        $this->pixabayHits = [['pageURL' => 'https://pixabay.com/photos/ferry-42/', 'largeImageURL' => 'https://pixabay.com/get/ferry.jpg', 'user' => 'Olle', 'user_id' => 7, 'tags' => 'ferry, Sea, sea, boat, archipelago, sea, ferry, summer']];
        [, , $article] = $this->rewrittenRssArticle();
        $this->runImageJob($article);
        $image = $article->fresh()->image;
        $this->assertSame(['Pixabay', 'Olle', 'https://pixabay.com/users/Olle-7/'], [$image->source_name, $image->credit_name, $image->credit_url]);
        // Pixabay only has a long, repetitive tag list: the alt text is its first three different tags.
        $this->assertSame('Ferry, Sea, boat', $image->alt_text);

        // Nothing found anywhere, or a download from an unknown host: the AI illustration as before.
        $this->pixabayHits = [];
        $this->pexelsPhotos = [array_replace_recursive($this->pexelsPhoto(), ['src' => ['large2x' => 'https://cdn.example/elsewhere.jpg']])];
        [, , $fallback] = $this->rewrittenRssArticle();
        $this->runImageJob($fallback);
        $this->assertTrue($fallback->fresh()->image->ai_generated);
        $this->assertNull($fallback->fresh()->image->source_name);
        Http::assertNotSent(fn ($request) => $request->url() === 'https://cdn.example/elsewhere.jpg');
    }

    public function test_hitta_fri_bild_returns_a_photo_with_its_credit_and_saving_keeps_the_credit(): void
    {
        [$admin, $superblog] = $this->superblog();
        $this->actingAs($admin)->postJson(route('admin.superblogs.articles.find-image', $superblog), ['title' => 'Hösten i skärgården'])
            ->assertUnprocessable()->assertJsonPath('message', fn (string $message) => str_contains($message, 'Pexels eller Pixabay saknas'));

        config(['services.stock_photos.pexels.api_key' => 'pexels-key']);
        $this->postJson(route('admin.superblogs.articles.find-image', $superblog), ['title' => 'Hösten i skärgården'])
            ->assertUnprocessable()->assertJsonPath('message', 'Ingen passande fri bild hittades. Prova att generera en med AI i stället.');
        Http::assertSent(fn ($request) => str_starts_with($request->url(), 'https://api.pexels.com/v1/search') && $request['query'] === 'Hösten i skärgården' && $request['locale'] === 'sv-SE');

        $this->pexelsPhotos = [$this->pexelsPhoto()];
        $response = $this->postJson(route('admin.superblogs.articles.find-image', $superblog), ['title' => 'Hösten i skärgården', 'query' => 'autumn ferry'])
            ->assertOk()->assertJsonPath('filename', 'pexels-photo.jpg')->assertJsonPath('credit.credit_name', 'Anna Berg')->assertJsonPath('credit.source_name', 'Pexels');
        $this->assertNotFalse(imagecreatefromstring(base64_decode($response->json('image'))));
        $this->assertDatabaseCount('media', 0);

        $this->post(route('admin.superblogs.articles.store', $superblog), [
            'title' => 'Photo story',
            'document' => json_encode(['version' => 1, 'blocks' => [
                ['id' => (string) Str::uuid(), 'type' => 'introduction', 'runs' => [['text' => 'An introduction that is long enough to be published as a teaser.']]],
            ]], JSON_THROW_ON_ERROR),
            'image' => UploadedFile::fake()->image('pexels-photo.jpg', 1200, 800),
            'image_alt_text' => 'A ferry',
            'image_source_name' => 'Pexels',
            'image_source_url' => 'https://www.pexels.com/photo/ferry-123/',
            'image_credit_name' => 'Anna Berg',
            'image_credit_url' => 'https://www.pexels.com/@anna',
        ])->assertRedirect();
        $image = Article::query()->where('title', 'Photo story')->firstOrFail()->image;
        $this->assertSame(['Pexels', 'Anna Berg'], [$image->source_name, $image->credit_name]);

        // An unknown source or an unsafe address is refused.
        $this->post(route('admin.superblogs.articles.store', $superblog), [
            'title' => 'Bad credit', 'document' => json_encode(['version' => 1, 'blocks' => []], JSON_THROW_ON_ERROR),
            'image_source_name' => 'Google', 'image_credit_url' => 'javascript:alert(1)',
        ])->assertSessionHasErrors(['image_source_name', 'image_credit_url']);
    }

    /** @return array<string, mixed> */
    private function pexelsPhoto(): array
    {
        return [
            'url' => 'https://www.pexels.com/photo/ferry-123/',
            'photographer' => 'Anna Berg',
            'photographer_url' => 'https://www.pexels.com/@anna',
            'alt' => 'A ferry in the archipelago',
            'src' => ['large2x' => 'https://images.pexels.com/photos/123/ferry.jpeg?w=1880'],
        ];
    }

    /** @return array{0: User, 1: Superblog, 2: Article} */
    private function rewrittenRssArticle(): array
    {
        [$admin, $superblog] = $this->superblog();
        $source = $superblog->rssSources()->create(['name' => 'News', 'url' => 'https://news.example/'.Str::uuid(), 'is_active' => true]);
        $item = $source->rssItems()->create(['title' => 'Source title', 'url' => 'https://news.example/'.Str::uuid(), 'content' => 'Original facts.']);
        $article = $superblog->articles()->create([
            'rss_item_id' => $item->getKey(),
            'title' => 'Source title',
            'slug' => 'source-'.Str::uuid(),
            'content' => '<p>Original facts.</p>',
            'source_type' => 'rss',
            'status' => 'draft',
            'is_selected_for_publication' => false,
        ]);
        app(ArticleRewriteDispatcher::class)->queue($article);
        $article->refresh();

        $this->mock(ArticleRewriteProvider::class)->shouldReceive('rewrite')->andReturn([
            'title' => 'A rewritten title',
            'introduction' => 'A faithful introduction that is long enough to be published as a teaser.',
            'image_keywords' => '  autumn   archipelago ferry ',
            'sections' => [['heading' => 'A section', 'paragraphs' => ['Details.'], 'bullet_items' => [], 'numbered_items' => [], 'subsections' => []]],
        ]);
        (new RewriteRssArticle((int) $article->getKey(), (string) $article->ai_job_token, app(ArticleWorkingFingerprint::class)->for($article)))
            ->handle(app(ArticleRewriteService::class), app(ArticleContentDocument::class), app(ArticleWorkingFingerprint::class));

        return [$admin, $superblog, $article->fresh()];
    }

    private function imageJobFor(Article $article): GenerateArticleImage
    {
        $job = null;
        Queue::assertPushed(GenerateArticleImage::class, function (GenerateArticleImage $pushed) use ($article, &$job): bool {
            if ($pushed->articleId === (int) $article->getKey()) {
                $job = $pushed;
            }

            return true;
        });

        return $job;
    }

    private function runImageJob(Article $article): void
    {
        $this->imageJobFor($article)->handle(app(ArticleImageService::class), app(ArticleContentDocument::class), app(ArticleWorkingFingerprint::class));
    }

    /** @return array{0: User, 1: Superblog} */
    private function superblog(): array
    {
        $admin = $this->user(true);
        $template = Template::create(['name' => 'Image template '.Str::uuid(), 'is_active' => true]);
        $slug = 'img-'.Str::lower(Str::random(8));
        $superblog = $admin->superblogs()->create(['template_id' => $template->id, 'name' => 'Image Superblog '.$slug, 'domain' => $slug.'.test']);

        return [$admin, $superblog];
    }

    private function user(bool $admin = false): User
    {
        $user = User::factory()->create();
        $user->forceFill(['approval_status' => 'approved', 'is_super_admin' => $admin])->save();

        return $user;
    }

    private function png(): string
    {
        $image = imagecreatetruecolor(30, 20);
        ob_start();
        imagepng($image);

        return (string) ob_get_clean();
    }
}
