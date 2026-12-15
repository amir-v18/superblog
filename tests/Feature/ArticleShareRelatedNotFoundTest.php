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
    public function test_an_article_has_share_links_and_manual_articles_first_in_related_with_a_placeholder_picture(string $seedKey): void
    {
        $superblog = $this->magazine($seedKey);
        $feed = $superblog->rssSources()->create(['name' => 'Skogsnytt', 'url' => 'https://feeds.example.test/rss.xml', 'is_active' => true]);
        $article = $this->published($superblog, 'Huvudartikel', now()->subDays(5), $feed);
        $sameFeed = $this->published($superblog, 'Samma flöde', now()->subDays(4), $feed);
        $this->published($superblog, 'Annat RSS', now()->subMinutes(5), $superblog->rssSources()->create(['name' => 'Annat', 'url' => 'https://feeds.example.test/other.xml', 'is_active' => true]));
        $this->published($superblog, 'Manuell ny', now()->subDays(6));
        $this->published($superblog, 'Manuell äldre', now()->subDays(7));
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
            ->getContent();

        // Both manual articles first, even though older; the RSS place goes to the same feed before a newer other feed.
        $related = substr($html, strpos($html, 'id="related-heading"'));
        $this->assertMatchesRegularExpression('/Manuell ny.*Manuell äldre.*Samma flöde/s', $related);
        $this->assertStringNotContainsString('Annat RSS', $related);
        $this->assertStringNotContainsString('Utkast', $related);
        $this->assertStringNotContainsString('Huvudartikel', $related);
        $this->assertStringContainsString('href="'.route('public.superblogs.articles.show', [$superblog, $sameFeed->published_slug]).'"', $related);
        // The manual articles have no image, so they get the placeholder; the RSS article without one does not.
        $this->assertSame(2, substr_count($related, 'data-related-placeholder'));
    }

    public function test_without_manual_articles_related_shows_rss_articles_from_the_same_feed_first(): void
    {
        $superblog = $this->magazine();
        $feed = $superblog->rssSources()->create(['name' => 'Skogsnytt', 'url' => 'https://feeds.example.test/rss.xml', 'is_active' => true]);
        $other = $superblog->rssSources()->create(['name' => 'Annat', 'url' => 'https://feeds.example.test/other.xml', 'is_active' => true]);
        $article = $this->published($superblog, 'Huvudartikel', now()->subDays(5), $feed);
        $this->published($superblog, 'Samma flöde', now()->subDays(4), $feed);
        foreach (['Nyast ett', 'Nyast två', 'Nyast tre'] as $i => $title) {
            $this->published($superblog, $title, now()->subHours($i + 1), $other);
        }

        $html = $this->get(route('public.superblogs.articles.show', [$superblog, $article->published_slug]))->assertOk()->getContent();
        $related = substr($html, strpos($html, 'id="related-heading"'));
        $this->assertMatchesRegularExpression('/Samma flöde.*Nyast ett.*Nyast två/s', $related);
        $this->assertStringNotContainsString('Nyast tre', $related);
        $this->assertStringNotContainsString('data-related-placeholder', $related);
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
                ->assertDontSee('rel="canonical"', false)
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
