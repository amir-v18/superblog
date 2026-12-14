<?php

namespace Tests\Feature\Admin;

use App\Contracts\ArticleRewriteProvider;
use App\Jobs\RewriteRssArticle;
use App\Models\Article;
use App\Models\Superblog;
use App\Services\ArticleImageService;
use App\Services\ArticleRewriteDispatcher;
use App\Services\ArticleRewriteService;
use App\Support\ArticleContentDocument;
use App\Support\ArticlePublicationSnapshot;
use App\Support\ArticleRewriteContract;
use App\Support\ArticleWorkingFingerprint;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Queue;
use Tests\Concerns\CreatesCustomerLinks;
use Tests\Concerns\CreatesPublishedArticleSnapshots;
use Tests\Concerns\CreatesSuperblogs;
use Tests\TestCase;

/** Search-engine title and description: written by the AI rewrite, editable in the editor, used on the public page. */
class ArticleMetaTest extends TestCase
{
    use CreatesCustomerLinks, CreatesPublishedArticleSnapshots, CreatesSuperblogs, RefreshDatabase;

    private const INTRODUCTION = 'En ingress som är lång nog att publiceras och visas som metabeskrivning.';

    public function test_the_ai_rewrite_writes_the_meta_title_and_description(): void
    {
        Queue::fake();
        $superblog = $this->makeSuperblog($this->makeUser(approved: true, superAdmin: true));
        $source = $superblog->rssSources()->create(['name' => 'News', 'url' => 'https://news.example/feed', 'is_active' => true]);
        $item = $source->rssItems()->create(['title' => 'Källrubrik', 'url' => 'https://news.example/a', 'content' => 'Fakta.']);
        $article = $superblog->articles()->create([
            'rss_item_id' => $item->getKey(), 'title' => 'Källrubrik', 'slug' => 'kallrubrik',
            'content' => '<p>Fakta.</p>', 'source_type' => 'rss', 'status' => 'draft', 'is_selected_for_publication' => false,
        ]);
        app(ArticleRewriteDispatcher::class)->queue($article);
        $article->refresh();
        $this->mock(ArticleRewriteProvider::class)->shouldReceive('rewrite')->andReturn([
            'title' => 'Omskriven rubrik',
            'introduction' => self::INTRODUCTION,
            'meta_title' => '  Kort   sökrubrik  ',
            'meta_description' => str_repeat('ord ', 60),
            'sections' => [],
        ]);

        (new RewriteRssArticle((int) $article->getKey(), (string) $article->ai_job_token, app(ArticleWorkingFingerprint::class)->for($article)))
            ->handle(app(ArticleRewriteService::class), app(ArticleContentDocument::class), app(ArticleWorkingFingerprint::class));

        $article->refresh();
        $this->assertSame('Kort sökrubrik', $article->meta_title);
        $this->assertLessThanOrEqual(Article::META_DESCRIPTION_MAX, mb_strlen($article->meta_description));
        $this->assertStringEndsWith('ord', $article->meta_description, 'Cut at a word, without an ellipsis.');
    }

    public function test_the_prompt_asks_for_both_and_a_missing_value_never_fails_the_rewrite(): void
    {
        $contract = new ArticleRewriteContract;

        $this->assertContains('meta_title', $contract->schema()['required']);
        $this->assertContains('meta_description', $contract->schema()['required']);
        $this->assertStringContainsString('meta_description', $contract->instructions());
        // About one A4 page, but only from the source's own facts.
        $this->assertStringContainsString('at least about 450 words', $contract->instructions());
        $this->assertStringContainsString('write as much as the source supports', $contract->instructions());

        $output = $contract->normalize(['title' => 'T', 'introduction' => 'I', 'sections' => []]);
        $this->assertSame(['', ''], [$output['meta_title'], $output['meta_description']]);
    }

    public function test_the_public_page_uses_them_and_falls_back_to_the_title_and_introduction(): void
    {
        [$superblog, $article] = $this->publishedArticle(['meta_title' => 'Sökrubrik', 'meta_description' => 'Sökbeskrivning för Google.']);

        $html = $this->get(route('public.superblogs.articles.show', [$superblog, $article->published_slug]))->assertOk()->getContent();
        $this->assertStringContainsString('<title>Sökrubrik</title>', $html);
        $this->assertStringContainsString('<meta name="description" content="Sökbeskrivning för Google.">', $html);
        $this->assertStringContainsString('Artikelns rubrik</h1>', $html, 'The H1 stays the article title.');

        $article->forceFill(['meta_title' => null, 'meta_description' => null])->save();
        $this->snapshotPublishedArticle($article);
        $html = $this->get(route('public.superblogs.articles.show', [$superblog, $article->published_slug]))->assertOk()->getContent();
        $this->assertStringContainsString('<title>Artikelns rubrik</title>', $html);
        $this->assertStringContainsString('<meta name="description" content="'.self::INTRODUCTION.'">', $html);
    }

    public function test_the_editor_saves_them_and_an_empty_field_means_automatic(): void
    {
        [$superblog, $article] = $this->publishedArticle(['meta_title' => 'Gammal sökrubrik']);
        $this->actingAs($this->admin);

        $this->get(route('admin.superblogs.articles.edit', [$superblog, $article]))->assertOk()
            ->assertSee('id="editor-seo-heading"', false)
            ->assertSee('value="Gammal sökrubrik"', false);

        $this->update($superblog, $article, ['meta_title' => str_repeat('x', Article::META_TITLE_MAX + 1)])->assertSessionHasErrors('meta_title');

        $this->update($superblog, $article, ['meta_title' => ' Ny sökrubrik ', 'meta_description' => ''])->assertSessionHasNoErrors();
        $article->refresh();
        $this->assertSame(['Ny sökrubrik', null], [$article->meta_title, $article->meta_description]);

        // A new search-engine text is an unpublished change, but not a content change for readers.
        $snapshots = app(ArticlePublicationSnapshot::class);
        $this->assertTrue($snapshots->hasWorkingChanges($article));
        $modified = $article->content_modified_at;
        $snapshots->publish($article);
        $this->assertEquals($modified, $article->fresh()->content_modified_at);
        $this->assertSame('Ny sökrubrik', $article->fresh()->published_snapshot['meta_title']);
    }

    public function test_a_version_published_before_the_fields_existed_shows_no_unpublished_changes(): void
    {
        [, $article] = $this->publishedArticle();
        $snapshot = $article->published_snapshot;
        unset($snapshot['meta_title'], $snapshot['meta_description']);
        $article->forceFill(['published_snapshot' => $snapshot])->save();

        $this->assertFalse(app(ArticlePublicationSnapshot::class)->hasWorkingChanges($article->fresh()));
    }

    public function test_the_image_prompt_bans_brands(): void
    {
        $prompt = app(ArticleImageService::class)->prompt('Nya Volvo XC90', 'Volvo visar sin nya bil.');

        $this->assertStringContainsString('No brands', $prompt);
        $this->assertStringContainsString('trademark', $prompt);
        $this->assertStringContainsString('generic, unbranded', $prompt);
    }

    private $admin;

    /** @return array{Superblog, Article} */
    private function publishedArticle(array $attributes = []): array
    {
        $this->admin ??= $this->makeUser(approved: true, superAdmin: true);
        $superblog = $this->makeSuperblog($this->admin);
        $superblog->update(['status' => 'published', 'domain' => 'tidningen.test']);
        $article = $superblog->articles()->create([
            'title' => 'Artikelns rubrik', 'slug' => 'artikelns-rubrik', 'content' => '', 'source_type' => 'manual',
            'status' => 'published', 'is_selected_for_publication' => true, 'published_at' => now()->subDay(),
        ]);
        $article->forceFill($attributes);
        (new ArticleContentDocument)->storeOn($article, $this->documentArray());
        $article->save();
        $this->addCustomerLinks($article);

        return [$superblog, $this->snapshotPublishedArticle($article)];
    }

    private function update(Superblog $superblog, Article $article, array $fields)
    {
        return $this->put(route('admin.superblogs.articles.update', [$superblog, $article]), [
            'title' => $article->title,
            'document' => json_encode($this->documentArray(), JSON_THROW_ON_ERROR),
            'links' => $this->customerLinks(),
            ...$fields,
        ]);
    }

    private ?array $document = null;

    /** Built once, so saving the same text again is not a content change. */
    private function documentArray(): array
    {
        return $this->document ??= [
            'version' => 1,
            'blocks' => [
                ['id' => '00000000-0000-4000-8000-000000000001', 'type' => 'introduction', 'runs' => [['text' => self::INTRODUCTION]]],
                $this->customerProductLinkBlock(),
            ],
        ];
    }
}
