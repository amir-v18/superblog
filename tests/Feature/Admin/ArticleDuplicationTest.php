<?php

namespace Tests\Feature\Admin;

use App\Enums\ArticleContentFormat;
use App\Models\Article;
use App\Models\Superblog;
use App\Support\ArticleContentDocument;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Tests\Concerns\CreatesPublishedArticleSnapshots;
use Tests\Concerns\CreatesSuperblogs;
use Tests\TestCase;

class ArticleDuplicationTest extends TestCase
{
    use CreatesPublishedArticleSnapshots, CreatesSuperblogs, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('article_media');
    }

    public function test_a_published_manual_article_is_copied_into_a_new_draft_with_its_own_image(): void
    {
        $admin = $this->makeUser(approved: true, superAdmin: true);
        $superblog = $this->makeSuperblog($admin);
        $source = $this->publishedArticleWithImage($superblog);

        $this->actingAs($admin)->get(route('admin.superblogs.articles.edit', [$superblog, $source]))
            ->assertSee('form="duplicate-article"', false);

        $response = $this->post(route('admin.superblogs.articles.duplicate', [$superblog, $source]));

        $copy = Article::query()->whereKeyNot($source->getKey())->sole();
        $response->assertRedirect(route('admin.superblogs.articles.edit', [$superblog, $copy]))
            ->assertSessionHas('status', 'Kopian har skapats som ett utkast. Ändra den och spara.');

        $this->assertSame('Hösten hemma (kopia)', $copy->title);
        $this->assertSame('hosten-hemma-kopia', $copy->slug);
        $this->assertSame('Anna Skribent', $copy->author_name);
        $this->assertSame('manual', $copy->source_type);
        $this->assertSame('draft', $copy->status);
        $this->assertFalse($copy->is_selected_for_publication);
        $this->assertNull($copy->published_at);
        $this->assertNull($copy->published_snapshot);
        $this->assertNull($copy->published_slug);

        // Customer links are copied.
        $this->assertSame(
            [['brand', 'https://kund.example.test', 'Kund AB'], ['product', 'https://kund.example.test/produkt', 'Produkten']],
            $copy->articleLinks()->orderBy('type')->get()->map(fn ($link) => [$link->type, $link->url, $link->anchor_text])->all(),
        );

        // The image is its own file and Media row, and the body's image block points at it.
        $image = $copy->image()->sole();
        $this->assertNotSame($source->image->path, $image->path);
        $this->assertStringStartsWith('articles/'.$copy->getKey().'/', $image->path);
        Storage::disk('article_media')->assertExists([$source->image->path, $image->path]);
        $this->assertSame('En lampa i ett vardagsrum', $image->alt_text);
        $blocks = app(ArticleContentDocument::class)->deserialize($copy->content)['blocks'];
        $this->assertSame($image->getKey(), collect($blocks)->firstWhere('type', 'image')['media_id']);

        // The original is untouched.
        $this->assertSame('published', $source->fresh()->status);
        $this->assertSame(1, $source->image()->count());
    }

    public function test_an_rss_article_is_copied_as_a_manual_article_without_its_rss_source(): void
    {
        $admin = $this->makeUser(approved: true, superAdmin: true);
        $superblog = $this->makeSuperblog($admin);
        $item = $superblog->rssSources()->create(['name' => 'Nyheter', 'url' => 'https://feeds.example.test/rss', 'is_active' => true])
            ->rssItems()->create(['title' => 'Källa', 'url' => 'https://news.example.test/1', 'content' => 'Originaltext.']);
        $source = $superblog->articles()->create([
            'rss_item_id' => $item->getKey(), 'title' => 'RSS-nyhet', 'slug' => 'rss-nyhet',
            'content' => '<p>Omskriven text.</p>', 'source_type' => 'rss', 'status' => 'draft',
        ]);
        $source->forceFill(['ai_status' => 'ready'])->save();

        $this->actingAs($admin)->post(route('admin.superblogs.articles.duplicate', [$superblog, $source]))->assertRedirect();

        $copy = Article::query()->whereKeyNot($source->getKey())->sole();
        $this->assertSame('manual', $copy->source_type);
        $this->assertNull($copy->rss_item_id);
        $this->assertSame('not_required', $copy->fresh()->ai_status);
        $this->assertSame('<p>Omskriven text.</p>', $copy->content);
        $this->assertSame($item->getKey(), $source->fresh()->rss_item_id);
    }

    public function test_only_staff_of_the_magazine_can_duplicate(): void
    {
        $admin = $this->makeUser(approved: true, superAdmin: true);
        $superblog = $this->makeSuperblog($admin);
        $source = $superblog->articles()->create([
            'title' => 'Utkast', 'slug' => 'utkast', 'content' => '<p>Text.</p>', 'source_type' => 'manual', 'status' => 'draft',
        ]);

        $this->actingAs($this->makeUser(approved: true))
            ->post(route('admin.superblogs.articles.duplicate', [$superblog, $source]))->assertForbidden();
        $this->assertSame(1, Article::query()->count());
    }

    private function publishedArticleWithImage(Superblog $superblog): Article
    {
        $article = $superblog->articles()->create([
            'title' => 'Hösten hemma', 'author_name' => 'Anna Skribent', 'slug' => 'hosten-hemma', 'content' => '{}',
            'content_format' => ArticleContentFormat::BlocksV1, 'source_type' => 'manual', 'status' => 'published',
            'is_selected_for_publication' => true, 'published_at' => Carbon::parse('2026-12-01 10:00:00'),
        ]);
        $path = 'articles/'.$article->getKey().'/original.jpg';
        Storage::disk('article_media')->put($path, 'image-bytes');
        $image = $article->image()->create(['path' => $path, 'filename' => 'original.jpg', 'mime_type' => 'image/jpeg', 'alt_text' => 'En lampa i ett vardagsrum']);
        app(ArticleContentDocument::class)->storeOn($article, ['version' => 1, 'blocks' => [
            ['id' => (string) Str::uuid(), 'type' => 'introduction', 'runs' => [['text' => 'En introduktion om hösten och nya produkter för hemmet.']]],
            ['id' => (string) Str::uuid(), 'type' => 'image', 'media_id' => $image->getKey(), 'caption' => ''],
            ['id' => (string) Str::uuid(), 'type' => 'paragraph', 'runs' => [
                ['text' => 'Prova '], ['text' => 'Produkten', 'href' => 'https://kund.example.test/produkt'], ['text' => '.'],
            ]],
        ]]);
        $article->save();
        $article->articleLinks()->createMany([
            ['type' => 'brand', 'url' => 'https://kund.example.test', 'anchor_text' => 'Kund AB'],
            ['type' => 'product', 'url' => 'https://kund.example.test/produkt', 'anchor_text' => 'Produkten'],
        ]);

        return $this->snapshotPublishedArticle($article->fresh());
    }
}
