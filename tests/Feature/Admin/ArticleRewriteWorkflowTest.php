<?php

namespace Tests\Feature\Admin;

use App\Contracts\ArticleRewriteProvider;
use App\Enums\ArticleContentFormat;
use App\Exceptions\ArticleRewriteException;
use App\Jobs\GenerateArticleImage;
use App\Jobs\RewriteRssArticle;
use App\Models\Article;
use App\Models\RssItem;
use App\Models\Superblog;
use App\Models\Template;
use App\Models\User;
use App\Services\ArticleRewriteDispatcher;
use App\Services\ArticleRewriteService;
use App\Support\ArticleContentDocument;
use App\Support\ArticleWorkingFingerprint;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Str;
use Symfony\Component\HttpKernel\Exception\HttpException;
use Tests\TestCase;

class ArticleRewriteWorkflowTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Queue::fake();
    }

    public function test_new_rss_articles_are_rewritten_to_blocks_without_changing_the_original_snapshot(): void
    {
        [$superblog, $rssItem] = $this->makeRssArticle();
        $article = $this->makeArticle($superblog, $rssItem);
        app(ArticleRewriteDispatcher::class)->queue($article);
        $article->refresh();

        $this->mock(ArticleRewriteProvider::class)
            ->shouldReceive('rewrite')
            ->once()
            ->with('Source title', 'Original facts and dates.')
            ->andReturn($this->rewrite());

        $this->runRewrite($article);

        $article->refresh();
        $this->assertSame('A rewritten title', $article->title);
        $this->assertSame(ArticleContentFormat::BlocksV1, $article->content_format);
        $this->assertSame('ready', $article->ai_status);
        $this->assertTrue($article->is_selected_for_publication);
        $this->assertSame('draft', $article->status);
        $this->assertNull($article->published_at);
        $this->assertSame('Original <strong>facts</strong> and dates.', $rssItem->fresh()->content);
        $this->assertSame('A source summary', $rssItem->fresh()->summary);

        $document = app(ArticleContentDocument::class)->readFrom($article);
        $this->assertSame('introduction', $document['blocks'][0]['type']);
        $this->assertSame('A faithful introduction.', $document['blocks'][0]['runs'][0]['text']);
        $this->assertSame(2, $document['blocks'][1]['level']);
        $this->assertSame('Rewritten details.', $document['blocks'][2]['runs'][0]['text']);
    }

    public function test_rewrite_preserves_article_links_and_media(): void
    {
        [$superblog, $rssItem] = $this->makeRssArticle();
        $article = $this->makeArticle($superblog, $rssItem);
        $link = $article->articleLinks()->create([
            'type' => 'brand',
            'url' => 'https://brand.example',
            'anchor_text' => 'Brand',
        ]);
        $media = $article->image()->create([
            'path' => 'articles/featured.webp',
            'filename' => 'featured.webp',
            'mime_type' => 'image/webp',
            'alt_text' => 'A source image',
        ]);
        app(ArticleRewriteDispatcher::class)->queue($article);
        $article->refresh();
        $this->mock(ArticleRewriteProvider::class)->shouldReceive('rewrite')->once()->andReturn($this->rewrite());

        $this->runRewrite($article);

        $this->assertDatabaseHas('article_links', ['id' => $link->id, 'article_id' => $article->id]);
        $this->assertDatabaseHas('media', ['id' => $media->id, 'article_id' => $article->id]);
    }

    public function test_failed_rewrite_stays_unselected_and_cannot_be_published(): void
    {
        [$staff, $superblog, $rssItem] = $this->makeAssignedRssArticle();
        $article = $this->makeArticle($superblog, $rssItem);
        app(ArticleRewriteDispatcher::class)->queue($article);
        $article->refresh();
        $job = $this->jobFor($article);
        $providerError = new ArticleRewriteException('Provider unavailable.');
        $this->mock(ArticleRewriteProvider::class)->shouldReceive('rewrite')->once()->andThrow($providerError);

        try {
            $job->handle(app(ArticleRewriteService::class), app(ArticleContentDocument::class), app(ArticleWorkingFingerprint::class));
            $this->fail('The failed provider call should be retried by the queue worker.');
        } catch (ArticleRewriteException) {
            $job->failed($providerError);
        }

        $article->refresh();
        $this->assertSame('failed', $article->ai_status);
        $this->assertFalse($article->is_selected_for_publication);

        $this->actingAs($staff)
            ->post(route('admin.superblogs.articles.publish', [$superblog, $article]))
            ->assertSessionHasErrors('ai');
        $this->assertSame('draft', $article->fresh()->status);
        $this->assertNull($article->fresh()->published_snapshot);

        $this->post(route('admin.superblogs.articles.retry-ai', [$superblog, $article]))
            ->assertRedirect()
            ->assertSessionHas('status', 'AI-omskrivningen har lagts i kön.');
        $this->assertSame('queued', $article->fresh()->ai_status);
        $this->assertFalse($article->fresh()->is_selected_for_publication);
    }

    public function test_rewrite_does_not_overwrite_an_editor_change_made_while_ai_is_running(): void
    {
        [$superblog, $rssItem] = $this->makeRssArticle();
        $article = $this->makeArticle($superblog, $rssItem);
        app(ArticleRewriteDispatcher::class)->queue($article);
        $article->refresh();

        $this->mock(ArticleRewriteProvider::class)
            ->shouldReceive('rewrite')
            ->once()
            ->andReturnUsing(function () use ($article): array {
                $article->forceFill(['title' => 'Editor changed title'])->save();

                return $this->rewrite();
            });

        $this->runRewrite($article);

        $article->refresh();
        $this->assertSame('Editor changed title', $article->title);
        $this->assertSame('failed', $article->ai_status);
        $this->assertFalse($article->is_selected_for_publication);
        $this->assertNull($article->published_snapshot);
    }

    public function test_manual_articles_are_not_queued_for_rewriting(): void
    {
        [$staff, $superblog] = $this->makeAssignedSuperblog();

        $this->actingAs($staff)->post(route('admin.superblogs.articles.store', $superblog), [
            'title' => 'Manual article',
            'slug' => 'manual-article',
            'document' => json_encode($this->document('Manual content.')),
        ])->assertRedirect();

        Queue::assertNothingPushed();
        $this->assertDatabaseHas('articles', [
            'slug' => 'manual-article',
            'source_type' => 'manual',
            'ai_status' => 'not_required',
        ]);
    }

    public function test_dispatcher_refuses_to_queue_an_already_published_article(): void
    {
        [$superblog, $rssItem] = $this->makeRssArticle();
        $article = $this->makeArticle($superblog, $rssItem, status: 'published');

        try {
            app(ArticleRewriteDispatcher::class)->queue($article);
            $this->fail('Published articles must never be queued for automatic rewriting.');
        } catch (HttpException $exception) {
            $this->assertSame(422, $exception->getStatusCode());
        }

        Queue::assertNothingPushed();
    }

    public function test_queued_processing_and_failed_articles_cannot_be_selected_or_published(): void
    {
        [$staff, $superblog, $rssItem] = $this->makeAssignedRssArticle();

        foreach (['queued', 'processing', 'failed'] as $status) {
            $item = $rssItem->rssSource->rssItems()->create([
                'title' => 'Source '.$status,
                'url' => 'https://news.example/'.$status,
                'content' => 'Source facts.',
            ]);
            $article = $this->makeArticle($superblog, $item);
            $article->forceFill(['ai_status' => $status, 'is_selected_for_publication' => true])->save();

            $this->actingAs($staff)
                ->put(route('admin.superblogs.articles.selection.update', $superblog), [
                    'visible_article_ids' => [$article->id],
                    'selected_article_ids' => [$article->id],
                ])->assertSessionHasErrors('selected_article_ids');

            $this->post(route('admin.superblogs.articles.publish', [$superblog, $article]))
                ->assertSessionHasErrors('ai');
            $this->post(route('admin.superblogs.articles.publish-selected', $superblog))
                ->assertSessionHasErrors('publication');

            $this->assertSame('draft', $article->fresh()->status);
            $this->assertNull($article->fresh()->published_snapshot);
        }
    }

    public function test_innehall_shows_clear_ai_statuses_and_retry_for_failed_articles(): void
    {
        [$superblog, $firstItem] = $this->makeRssArticle();
        $statuses = ['queued', 'processing', 'ready', 'failed'];

        foreach ($statuses as $index => $status) {
            $item = $index === 0 ? $firstItem : $firstItem->rssSource->rssItems()->create([
                'title' => 'Source '.$status,
                'url' => 'https://news.example/'.$status,
                'content' => 'Source facts.',
            ]);
            $article = $this->makeArticle($superblog, $item);
            $article->forceFill([
                'ai_status' => $status,
                'ai_error' => $status === 'failed' ? 'Källtexten kunde inte skrivas om.' : null,
                'is_selected_for_publication' => $status === 'ready',
            ])->save();
        }

        $this->actingAs($superblog->user)
            ->get(route('admin.superblogs.edit', [$superblog, 'flik' => 'innehall']))
            ->assertOk()
            ->assertSee('AI väntar')
            ->assertSee('AI skriver om artikeln…')
            ->assertSee('AI redo för granskning')
            ->assertSee('AI-omskrivningen misslyckades')
            ->assertSee('Källtexten kunde inte skrivas om.')
            ->assertSee('Försök igen')
            ->assertDontSee('role="progressbar"', false)
            ->assertSee('data-ai-status-active="true"', false);
    }

    public function test_innehall_lists_the_article_being_rewritten_first_then_the_most_recently_finished(): void
    {
        [$superblog, $firstItem] = $this->makeRssArticle();
        $articles = [
            // title => [ai_status, minutes since the article last changed]
            'Rewriting now' => ['processing', 30],
            'Waiting for AI' => ['queued', 20],
            'Finished earlier' => ['ready', 10],
            'Just finished' => ['ready', 1],
        ];

        foreach (array_keys($articles) as $index => $title) {
            [$status, $minutesAgo] = $articles[$title];
            $item = $index === 0 ? $firstItem : $firstItem->rssSource->rssItems()->create([
                'title' => $title,
                'url' => 'https://news.example/'.Str::slug($title),
                'content' => 'Source facts.',
            ]);
            $this->makeArticle($superblog, $item)->forceFill([
                'title' => $title,
                'ai_status' => $status,
                'updated_at' => now()->subMinutes($minutesAgo),
            ])->save();
        }

        $this->actingAs($superblog->user)
            ->get(route('admin.superblogs.edit', [$superblog, 'flik' => 'innehall']))
            ->assertOk()
            ->assertSeeInOrder(['Rewriting now', 'Just finished', 'Finished earlier', 'Waiting for AI']);
    }

    public function test_published_article_status_takes_priority_over_ai_review_status(): void
    {
        [$superblog, $rssItem] = $this->makeRssArticle();
        $article = $this->makeArticle($superblog, $rssItem, status: 'published');
        $article->forceFill(['ai_status' => 'ready', 'is_selected_for_publication' => true])->save();

        $this->actingAs($superblog->user)
            ->get(route('admin.superblogs.edit', [$superblog, 'flik' => 'innehall']))
            ->assertOk()
            ->assertSee('Publicerad')
            ->assertDontSee('AI redo för granskning');
    }

    public function test_authorized_editor_can_poll_ai_status_changes(): void
    {
        [$staff, $superblog, $rssItem] = $this->makeAssignedRssArticle();
        $article = $this->makeArticle($superblog, $rssItem);
        $article->forceFill(['ai_status' => 'queued'])->save();
        $url = route('admin.superblogs.articles.ai-status', $superblog);

        $this->actingAs($staff)->getJson($url)
            ->assertOk()
            ->assertHeader('Cache-Control', 'no-store, private')
            ->assertJsonPath('has_active', true)
            ->assertJsonPath('articles.0.status', 'queued')
            ->assertJsonPath('articles.0.selected', false);

        $article->forceFill(['ai_status' => 'processing'])->save();
        $this->getJson($url)->assertJsonPath('articles.0.status', 'processing');

        $article->forceFill(['ai_status' => 'ready', 'is_selected_for_publication' => true])->save();
        $this->getJson($url)
            ->assertJsonPath('has_active', false)
            ->assertJsonPath('articles.0.status', 'ready')
            ->assertJsonPath('articles.0.selected', true);
    }

    public function test_poll_reports_the_completed_rewrite_and_stops_active_polling(): void
    {
        [$staff, $superblog, $rssItem] = $this->makeAssignedRssArticle();
        $article = $this->makeArticle($superblog, $rssItem);
        app(ArticleRewriteDispatcher::class)->queue($article);
        $url = route('admin.superblogs.articles.ai-status', $superblog);

        $this->actingAs($staff)->getJson($url)
            ->assertOk()
            ->assertJsonPath('has_active', true)
            ->assertJsonPath('articles.0.status', 'queued');

        $this->mock(ArticleRewriteProvider::class)->shouldReceive('rewrite')->once()->andReturn($this->rewrite());
        $this->runRewrite($article->fresh());

        // The rewrite is done, but polling continues while the automatic image is being made.
        $this->getJson($url)
            ->assertOk()
            ->assertJsonPath('has_active', true)
            ->assertJsonPath('articles.0.status', 'image');
        $article->fresh()->forceFill(['ai_image_status' => null])->save();

        $this->getJson($url)
            ->assertOk()
            ->assertHeader('Cache-Control', 'no-store, private')
            ->assertJsonPath('has_active', false)
            ->assertJsonPath('articles.0.status', 'ready')
            ->assertJsonPath('articles.0.selected', true);

        $this->assertTrue($article->fresh()->is_selected_for_publication);
        Queue::assertPushedTimes(RewriteRssArticle::class, 1);
        // The finished rewrite queues its illustration separately.
        Queue::assertPushedTimes(GenerateArticleImage::class, 1);
    }

    public function test_unassigned_editor_cannot_poll_or_retry_ai_rewriting(): void
    {
        [$superblog, $rssItem] = $this->makeRssArticle();
        $article = $this->makeArticle($superblog, $rssItem);
        $article->forceFill(['ai_status' => 'failed'])->save();
        $unassignedEditor = User::factory()->create(['approval_status' => 'approved']);

        $this->actingAs($unassignedEditor)
            ->getJson(route('admin.superblogs.articles.ai-status', $superblog))
            ->assertForbidden();

        $this->post(route('admin.superblogs.articles.retry-ai', [$superblog, $article]))
            ->assertForbidden();
    }

    private function runRewrite(Article $article): void
    {
        $job = $this->jobFor($article);
        $job->handle(app(ArticleRewriteService::class), app(ArticleContentDocument::class), app(ArticleWorkingFingerprint::class));
    }

    private function jobFor(Article $article): RewriteRssArticle
    {
        return new RewriteRssArticle(
            (int) $article->getKey(),
            (string) $article->ai_job_token,
            app(ArticleWorkingFingerprint::class)->for($article),
        );
    }

    private function rewrite(): array
    {
        return [
            'title' => 'A rewritten title',
            'introduction' => 'A faithful introduction.',
            'sections' => [[
                'heading' => 'A main section',
                'paragraphs' => ['Rewritten details.'],
                'bullet_items' => [],
                'numbered_items' => [],
                'subsections' => [],
            ]],
        ];
    }

    private function document(string $introduction): array
    {
        return [
            'version' => 1,
            'blocks' => [[
                'id' => (string) Str::uuid(),
                'type' => 'introduction',
                'runs' => [['text' => $introduction]],
            ]],
        ];
    }

    private function makeRssArticle(): array
    {
        $owner = User::factory()->create(['approval_status' => 'approved', 'is_super_admin' => true]);
        $superblog = $this->makeSuperblog($owner);
        $source = $superblog->rssSources()->create(['name' => 'News', 'url' => 'https://news.example/feed.xml', 'is_active' => true]);
        $rssItem = $source->rssItems()->create([
            'title' => 'Source title',
            'url' => 'https://news.example/story',
            'content' => 'Original <strong>facts</strong> and dates.',
            'summary' => 'A source summary',
        ]);

        return [$superblog, $rssItem];
    }

    private function makeAssignedRssArticle(): array
    {
        [$superblog, $item] = $this->makeRssArticle();
        $staff = User::factory()->create(['approval_status' => 'approved']);
        $superblog->staff()->attach($staff->getKey());

        return [$staff, $superblog, $item];
    }

    private function makeArticle(Superblog $superblog, RssItem $item, string $status = 'draft'): Article
    {
        return $superblog->articles()->create([
            'rss_item_id' => $item->getKey(),
            'title' => $item->title,
            'slug' => 'source-title-'.Str::uuid(),
            'content' => '<p>Original facts and dates.</p>',
            'source_type' => 'rss',
            'status' => $status,
            'is_selected_for_publication' => false,
        ]);
    }

    private function makeAssignedSuperblog(): array
    {
        $owner = User::factory()->create(['approval_status' => 'approved', 'is_super_admin' => true]);
        $staff = User::factory()->create(['approval_status' => 'approved']);
        $superblog = $this->makeSuperblog($owner);
        $superblog->staff()->attach($staff->getKey());

        return [$staff, $superblog];
    }

    private function makeSuperblog(User $owner): Superblog
    {
        $template = Template::create(['name' => 'AI template '.Str::uuid(), 'slug' => 'ai-'.Str::uuid(), 'layout' => 'layouts.public', 'is_active' => true]);

        return $owner->superblogs()->create(['template_id' => $template->id, 'name' => 'AI Superblog', 'slug' => 'ai-'.Str::uuid()]);
    }
}
