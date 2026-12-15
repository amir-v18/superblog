<?php

namespace Tests\Feature;

use App\Models\Article;
use App\Models\Superblog;
use App\Models\User;
use App\Support\ArticlePublicationSnapshot;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Concerns\CreatesSuperblogs;
use Tests\TestCase;

/** Share links and "Läs också" under every template's article, and a published magazine's own 404 page. */
class ArticleShareRelatedNotFoundTest extends TestCase
{
    use CreatesSuperblogs, RefreshDatabase;

    private User $admin;

    public static function templates(): array
    {
        return [
            'Modern' => ['template-modern'],
            'Klassisk' => ['template-classic'],
            'Rutor' => ['template-rutor'],
            'Äventyr' => ['template-aventyr'],
            'Inredning' => ['template-inredning'],
        ];
    }

    #[DataProvider('templates')]
    public function test_an_article_has_share_links_and_related_articles_from_the_same_feed_first(string $seedKey): void
    {
        $superblog = $this->magazine($seedKey);
        $feed = $superblog->rssSources()->create(['name' => 'Skogsnytt', 'url' => 'https://feeds.example.test/rss.xml', 'is_active' => true]);
        $article = $this->published($superblog, 'Huvudartikel', now()->subDays(5), $feed);
        $sameFeed = $this->published($superblog, 'Samma flöde', now()->subDays(4), $feed);
        foreach (['Nyast ett', 'Nyast två', 'Nyast tre'] as $i => $title) {
            $this->published($superblog, $title, now()->subHours($i + 1));
        }
        $superblog->articles()->create([
            'title' => 'Utkast', 'slug' => 'utkast', 'content' => '<p>Text.</p>', 'source_type' => 'manual', 'status' => 'draft',
        ]);

        $url = route('public.superblogs.articles.show', [$superblog, $article->published_slug]);
        $html = $this->get($url)->assertOk()
            ->assertSee('Dela artikeln')
            ->assertSee('https://www.facebook.com/sharer/sharer.php?u='.rawurlencode($url), false)
            ->assertSee('https://www.linkedin.com/sharing/share-offsite/?url='.rawurlencode($url), false)
            ->assertSee('mailto:?subject=Huvudartikel', false)
            ->assertSee('data-copy-link="'.$url.'"', false)
            ->assertSee('Läs också')
            ->assertSeeInOrder(['Samma flöde', 'Nyast ett', 'Nyast två'])
            ->assertDontSee('Nyast tre')
            ->assertDontSee('Utkast')
            ->getContent();

        // The article itself is not among its related articles.
        $related = substr($html, strpos($html, 'id="related-heading"'));
        $this->assertStringNotContainsString('Huvudartikel', $related);
        $this->assertStringContainsString('href="'.route('public.superblogs.articles.show', [$superblog, $sameFeed->published_slug]).'"', $related);
    }

    public function test_the_preview_of_an_offline_magazine_relates_selected_articles_inside_the_preview(): void
    {
        $superblog = $this->magazine();
        $superblog->update(['status' => 'draft']);
        $article = $this->selected($superblog, 'Vald ett');
        $other = $this->selected($superblog, 'Vald två');
        $superblog->articles()->create([
            'title' => 'Ej vald', 'slug' => 'ej-vald', 'content' => '<p>Text.</p>', 'source_type' => 'manual', 'status' => 'draft',
        ]);

        $this->actingAs($this->admin)->get(route('admin.superblogs.preview.article', [$superblog, $article]))
            ->assertOk()
            ->assertSee('href="'.route('admin.superblogs.preview.article', [$superblog, $other]).'"', false)
            ->assertDontSee('Ej vald');
    }

    #[DataProvider('templates')]
    public function test_a_published_magazine_has_its_own_404_in_its_template(string $seedKey): void
    {
        $superblog = $this->magazine($seedKey);

        foreach (['http://tidningen.test/finns-inte', 'http://tidningen.test/articles/finns-inte'] as $url) {
            $this->get($url)
                ->assertNotFound()
                ->assertSee('Sidan finns inte')
                ->assertSee('<meta name="robots" content="noindex, follow">', false)
                ->assertSee('action="'.route('public.superblogs.search', $superblog).'"', false)
                ->assertSee('href="'.route('public.superblogs.pages.show', [$superblog, 'om-oss']).'"', false)
                ->assertSee('Tidningen')
                ->assertDontSee('Pressverket')
                ->assertDontSee('aria-label="Brödsmulor"', false);
        }
    }

    public function test_an_unpublished_magazine_keeps_the_plain_404(): void
    {
        $superblog = $this->magazine();
        $superblog->update(['status' => 'draft']);

        $this->get('http://tidningen.test/finns-inte')
            ->assertNotFound()
            ->assertSee('aria-label="Brödsmulor"', false)
            ->assertDontSee('Tidningen');
    }

    private function magazine(string $seedKey = 'template-modern'): Superblog
    {
        $this->admin = $this->makeUser(approved: true, superAdmin: true);
        $superblog = $this->makeSuperblog($this->admin);
        $superblog->template->forceFill(['seed_key' => $seedKey])->save();
        $superblog->update(['name' => 'Tidningen', 'status' => 'published', 'domain' => 'tidningen.test']);

        return $superblog;
    }

    private function published(Superblog $superblog, string $title, $publishedAt, $feed = null): Article
    {
        $item = $feed?->rssItems()->create(['title' => 'Original '.$title, 'url' => 'https://news.example.test/'.str($title)->slug(), 'content' => 'Text.']);
        $article = $superblog->articles()->create([
            'rss_item_id' => $item?->getKey(), 'title' => $title, 'slug' => str($title)->slug(), 'content' => '<p>Text.</p>',
            'source_type' => $item ? 'rss' : 'manual', 'status' => 'draft', 'is_selected_for_publication' => true, 'published_at' => $publishedAt,
        ]);
        app(ArticlePublicationSnapshot::class)->publish($article);

        return $article->fresh();
    }

    private function selected(Superblog $superblog, string $title): Article
    {
        return $superblog->articles()->create([
            'title' => $title, 'slug' => str($title)->slug(), 'content' => '<p>Text.</p>', 'source_type' => 'manual',
            'status' => 'draft', 'is_selected_for_publication' => true,
        ]);
    }
}
