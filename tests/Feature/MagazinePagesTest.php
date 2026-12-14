<?php

namespace Tests\Feature;

use App\Models\Article;
use App\Models\Superblog;
use App\Models\User;
use App\Support\ArticlePublicationSnapshot;
use App\Support\ArticleSlug;
use App\Support\MagazinePages;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Concerns\CreatesSuperblogs;
use Tests\TestCase;

/**
 * Om oss, Kontakt and Integritetspolicy: one page each per magazine, linked from every header and footer, edited and
 * published in the article editor, and showing a default text until a version is published.
 */
class MagazinePagesTest extends TestCase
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
    public function test_every_page_has_its_default_text_in_the_templates_layout_and_is_linked_from_the_footer_and_mostly_the_header(string $seedKey): void
    {
        $superblog = $this->magazine($seedKey);

        foreach ([route('public.superblogs.show', $superblog), $this->articleUrl($superblog)] as $url) {
            $html = $this->get($url)->assertOk()->getContent();
            $header = $this->part($html, '<header', '</header>');
            $footer = $this->part($html, '<footer', '</footer>');

            foreach (array_keys(MagazinePages::PAGES) as $slug) {
                $href = 'href="'.route('public.superblogs.pages.show', [$superblog, $slug]).'"';
                $this->assertStringContainsString($href, $footer, "{$seedKey}: footer of {$url}");
                // Integritetspolicy is only in the footer.
                $slug === 'integritetspolicy'
                    ? $this->assertStringNotContainsString($href, $header, "{$seedKey}: header of {$url}")
                    : $this->assertStringContainsString($href, $header, "{$seedKey}: header of {$url}");
            }
            $this->assertStringNotContainsString('Guider', $html);
        }

        foreach (MagazinePages::PAGES as $slug => $title) {
            $this->get(route('public.superblogs.pages.show', [$superblog, $slug]))
                ->assertOk()
                ->assertViewHas('layout', config("templates.list.{$seedKey}.page_layout"))
                ->assertSee("<title>{$title} – Tidningen</title>", false)
                ->assertSee(">{$title}</h1>", false);
        }

        $this->get(route('public.superblogs.pages.show', [$superblog, 'om-oss']))
            ->assertSee('Tidningen är ett digitalt magasin som ges ut av Våning 18 AB.');
        $this->get(route('public.superblogs.pages.show', [$superblog, 'integritetspolicy']))
            ->assertSee('<h2', false)
            ->assertSee('Integritetsskyddsmyndigheten (IMY)');
    }

    public function test_the_contact_page_always_names_the_publisher(): void
    {
        config(['publisher.email' => 'info@example.test', 'publisher.org_number' => '556000-0000']);
        $superblog = $this->magazine();

        $this->get(route('public.superblogs.pages.show', [$superblog, 'kontakt']))
            ->assertOk()
            ->assertSee('Redaktionen på Tidningen')
            ->assertSee('href="mailto:info@example.test"', false)
            ->assertSee('556000-0000');
    }

    public function test_innehall_lists_the_pages_and_edit_opens_the_article_editor_with_the_default_text(): void
    {
        $superblog = $this->magazine();

        $this->actingAs($this->admin)->get(route('admin.superblogs.edit', [$superblog, 'flik' => 'innehall']))
            ->assertOk()
            ->assertSee('4 Innehåll')
            ->assertDontSee('4 Sidor')
            ->assertSee('href="'.route('admin.superblogs.pages.edit', [$superblog, 'om-oss']).'"', false)
            ->assertSee('Standardtext');

        $response = $this->actingAs($this->admin)->get(route('admin.superblogs.pages.edit', [$superblog, 'om-oss']));
        $page = $superblog->magazinePages()->sole();
        $response->assertRedirect(route('admin.superblogs.articles.edit', [$superblog, $page]));

        $this->assertSame(['om-oss', 'page', 'draft', 'Om oss'], [$page->page, $page->source_type, $page->status, $page->title]);
        $this->assertStringContainsString('Tidningen är ett digitalt magasin', $page->content);

        // Opening it again uses the same row.
        $this->actingAs($this->admin)->get(route('admin.superblogs.pages.edit', [$superblog, 'om-oss']))
            ->assertRedirect(route('admin.superblogs.articles.edit', [$superblog, $page]));
        $this->assertSame(1, $superblog->magazinePages()->count());

        $this->actingAs($this->admin)->get(route('admin.superblogs.articles.edit', [$superblog, $page]))
            ->assertOk()
            ->assertSee('Redigera sida')
            ->assertSee('Tidningen är ett digitalt magasin')
            ->assertDontSee('Duplicera')
            ->assertDontSee('id="editor-backlinks-heading"', false)
            ->assertDontSee('id="article-author-name"', false);
    }

    public function test_a_page_is_published_from_the_editor_and_only_then_replaces_the_default_text(): void
    {
        $superblog = $this->magazine();
        $page = MagazinePages::articleForEditing($superblog, 'om-oss');
        $url = route('public.superblogs.pages.show', [$superblog, 'om-oss']);

        // Saved as a draft: the magazine still shows the default text. A short text is fine for a page.
        $this->actingAs($this->admin)
            ->put(route('admin.superblogs.articles.update', [$superblog, $page]), $this->save('Om tidningen', 'Vi skriver om skog. Läs mer på https://example.test.'))
            ->assertSessionHasNoErrors();
        $this->get($url)->assertSee('digitalt magasin som ges ut av')->assertDontSee('Vi skriver om skog.');

        $this->actingAs($this->admin)
            ->put(route('admin.superblogs.articles.update', [$superblog, $page]), $this->save('Om tidningen', 'Vi skriver om skog. Läs mer på https://example.test.', publish: true))
            ->assertSessionHasNoErrors();

        $this->get($url)
            ->assertOk()
            ->assertSee('Om tidningen</h1>', false)
            ->assertSee('Vi skriver om skog.')
            ->assertDontSee('digitalt magasin som ges ut av');
        // A link on a page is an ordinary link, not a customer link.
        $this->assertSame(0, $page->articleLinks()->count());

        $this->actingAs($this->admin)->get(route('admin.superblogs.edit', [$superblog, 'flik' => 'innehall']))->assertSee('Publicerad');
    }

    public function test_pages_never_appear_among_the_articles(): void
    {
        $superblog = $this->magazine();
        $page = MagazinePages::articleForEditing($superblog, 'kontakt');
        $this->actingAs($this->admin)->put(route('admin.superblogs.articles.update', [$superblog, $page]), $this->save('Kontakta oss', 'Skriv till oss.', publish: true));
        $page->refresh();

        $this->assertSame(0, $superblog->articles()->count());
        $this->get(route('public.superblogs.articles.show', [$superblog, $page->published_slug]))->assertNotFound();
        $front = $this->get(route('public.superblogs.show', $superblog))->assertOk()->getContent();
        $this->assertStringNotContainsString('Kontakta oss', $front);
        $this->assertStringNotContainsString('/articles/'.$page->published_slug, $this->get(route('public.superblogs.sitemap', $superblog))->getContent());

        // An ordinary article with the same title gets its own address next to the page's.
        $article = $superblog->articles()->create(['title' => 'Kontakta oss', 'slug' => ArticleSlug::forTitle($superblog, 'Kontakta oss'), 'content' => '<p>x</p>', 'source_type' => 'manual', 'status' => 'draft']);
        $this->assertSame('kontakta-oss-2', $article->slug);
    }

    public function test_a_page_cannot_be_deleted_or_duplicated(): void
    {
        $superblog = $this->magazine();
        $page = MagazinePages::articleForEditing($superblog, 'om-oss');

        $this->actingAs($this->admin)->delete(route('admin.superblogs.articles.destroy', [$superblog, $page]))->assertNotFound();
        $this->actingAs($this->admin)->post(route('admin.superblogs.articles.duplicate', [$superblog, $page]))->assertNotFound();
        $this->assertSame(1, Article::withoutGlobalScopes()->count());
    }

    public function test_the_preview_of_an_offline_magazine_shows_the_saved_page_and_public_pages_are_hidden(): void
    {
        $superblog = $this->magazine();
        $superblog->update(['status' => 'draft']);
        $page = MagazinePages::articleForEditing($superblog, 'om-oss');
        $this->actingAs($this->admin)->put(route('admin.superblogs.articles.update', [$superblog, $page]), $this->save('Om oss', 'Ett sparat utkast.'));

        $this->get(route('public.superblogs.pages.show', [$superblog, 'om-oss']))->assertNotFound();

        $preview = $this->actingAs($this->admin)->get(route('admin.superblogs.preview.page', [$superblog, 'om-oss']))
            ->assertOk()
            ->assertHeader('X-Robots-Tag', 'noindex, nofollow')
            ->assertSee('Ett sparat utkast.')
            ->getContent();
        // The edit link opens the editor, and the menu stays inside the preview.
        $this->assertStringContainsString('href="'.route('admin.superblogs.pages.edit', [$superblog, 'om-oss']).'"', $preview);
        $this->assertStringContainsString('href="'.route('admin.superblogs.preview.page', [$superblog, 'kontakt']).'"', $preview);
    }

    public function test_only_the_three_pages_exist_and_the_sitemap_lists_them(): void
    {
        $superblog = $this->magazine();

        $this->get('http://tidningen.test/annan-sida')->assertNotFound();
        $sitemap = $this->get(route('public.superblogs.sitemap', $superblog))->assertOk()->getContent();
        foreach (array_keys(MagazinePages::PAGES) as $slug) {
            $this->assertStringContainsString('<loc>'.route('public.superblogs.pages.show', [$superblog, $slug]).'</loc>', $sitemap);
        }
    }

    private function magazine(string $seedKey = 'template-modern'): Superblog
    {
        $this->admin = $this->makeUser(approved: true, superAdmin: true);
        $superblog = $this->makeSuperblog($this->admin);
        $superblog->template->forceFill(['seed_key' => $seedKey])->save();
        $superblog->update(['name' => 'Tidningen', 'status' => 'published', 'domain' => 'tidningen.test']);

        return $superblog;
    }

    private function articleUrl(Superblog $superblog): string
    {
        $article = $superblog->articles()->create([
            'title' => 'En artikel', 'slug' => 'en-artikel', 'content' => '<p>Text.</p>', 'source_type' => 'rss',
            'status' => 'draft', 'is_selected_for_publication' => true,
        ]);
        app(ArticlePublicationSnapshot::class)->publish($article);

        return route('public.superblogs.articles.show', [$superblog, $article->fresh()->published_slug]);
    }

    private function save(string $title, string $text, bool $publish = false): array
    {
        return array_filter([
            'title' => $title,
            'document' => json_encode(['version' => 1, 'blocks' => [
                ['id' => (string) Str::uuid(), 'type' => 'introduction', 'runs' => [['text' => $text]]],
            ]]),
            'publish_after_save' => $publish ? '1' : null,
        ]);
    }

    private function part(string $html, string $open, string $close): string
    {
        $start = strpos($html, $open);
        $this->assertNotFalse($start, "No {$open} on the page.");

        return substr($html, $start, strrpos($html, $close) - $start);
    }
}
