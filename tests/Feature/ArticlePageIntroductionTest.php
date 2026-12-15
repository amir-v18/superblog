<?php

namespace Tests\Feature;

use App\Models\Article;
use App\Models\Superblog;
use App\Support\ArticleContentDocument;
use App\Support\ArticlePage;
use App\Support\SuperblogHomeContent;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Tests\Concerns\CreatesPublishedArticleSnapshots;
use Tests\Concerns\CreatesSuperblogs;
use Tests\TestCase;

/** The introduction that front-page cards show: the article's first paragraph, from the version the page shows. */
class ArticlePageIntroductionTest extends TestCase
{
    use CreatesPublishedArticleSnapshots, CreatesSuperblogs, RefreshDatabase;

    public function test_a_block_article_gives_its_introduction_block_as_text(): void
    {
        $article = $this->article($this->magazine('draft'), 'Structured story');
        $this->storeBlocks($article, 'Hösten börjar med kalla nätter och klara dagar.');

        $this->assertSame('Hösten börjar med kalla nätter och klara dagar.', $this->introduction($article->fresh()));
    }

    public function test_an_older_html_article_gives_its_first_paragraph_as_plain_text(): void
    {
        $article = $this->article(
            $this->magazine('draft'),
            'Legacy story',
            '<h2>Rubrik</h2><p>Första <strong>stycket</strong> med en <a href="https://example.test">länk</a>.</p><p>Andra stycket.</p><script>alert(1)</script>',
        );

        $this->assertSame('Första stycket med en länk.', $this->introduction($article));
    }

    public function test_an_article_without_text_gives_an_empty_introduction(): void
    {
        $superblog = $this->magazine('draft');

        $this->assertSame('', $this->introduction($this->article($superblog, 'Empty legacy story', '')));
        $this->assertSame('', $this->introduction($this->article($superblog, 'Markup only story', '<p> </p><img src="x.jpg" alt="">')));

        // A structured document that cannot be read does not break the front page.
        $broken = $this->article($superblog, 'Broken document story');
        $broken->forceFill(['content' => '{not json', 'content_format' => 'blocks_v1'])->save();
        $this->assertSame('', $this->introduction($broken->fresh()));
    }

    public function test_a_published_magazine_shows_the_published_introduction_not_a_later_draft(): void
    {
        $superblog = $this->magazine('published');
        $article = $superblog->articles()->create([
            'title' => 'Published story',
            'slug' => 'published-story',
            'content' => '',
            'source_type' => 'manual',
            'status' => 'published',
            'is_selected_for_publication' => true,
            'published_at' => now(),
        ]);
        $this->storeBlocks($article, 'Den publicerade ingressen som läsarna ser.');
        $this->snapshotPublishedArticle($article);

        // An editor changes the working version afterwards without publishing it.
        $this->storeBlocks($article->fresh(), 'Ett opublicerat utkast till ny ingress.');
        $this->assertStringContainsString('opublicerat utkast', $article->fresh()->content);

        // The public front page and the preview both take their articles from here.
        $frontPageArticle = app(SuperblogHomeContent::class)->for($superblog)['articles']->sole();

        $this->assertSame('Den publicerade ingressen som läsarna ser.', $this->introduction($frontPageArticle));
    }

    private function introduction(Article $article): string
    {
        return app(ArticlePage::class)->introduction($article);
    }

    private function magazine(string $status): Superblog
    {
        $superblog = $this->makeSuperblog($this->makeUser(approved: true, superAdmin: true));
        $superblog->update(['status' => $status, 'domain' => 'ingress.test']);

        return $superblog;
    }

    private function article(Superblog $superblog, string $title, string $content = '<p>Text.</p>'): Article
    {
        return $superblog->articles()->create([
            'title' => $title,
            'slug' => Str::slug($title),
            'content' => $content,
            'source_type' => 'manual',
            'status' => 'draft',
            'is_selected_for_publication' => true,
        ]);
    }

    private function storeBlocks(Article $article, string $introduction): void
    {
        app(ArticleContentDocument::class)->storeOn($article, ['version' => 1, 'blocks' => [
            ['id' => (string) Str::uuid(), 'type' => 'introduction', 'runs' => [['text' => $introduction]]],
            ['id' => (string) Str::uuid(), 'type' => 'paragraph', 'runs' => [['text' => 'Brödtext som inte är ingress.']]],
        ]]);
        $article->save();
    }
}
