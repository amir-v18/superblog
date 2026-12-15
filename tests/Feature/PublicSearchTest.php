<?php

namespace Tests\Feature;

use App\Models\Article;
use App\Models\Superblog;
use App\Models\User;
use App\Support\ArticlePublicationSnapshot;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\CreatesSuperblogs;
use Tests\TestCase;

/** Reader search on a published magazine (App\Support\ArticleSearch). Runs on SQLite; the MySQL body path differs. */
class PublicSearchTest extends TestCase
{
    use CreatesSuperblogs, RefreshDatabase;

    private User $admin;

    public function test_it_finds_published_articles_by_title_and_text_with_title_matches_first(): void
    {
        $superblog = $this->magazine();
        $older = $this->published($superblog, 'Vinterdäck för elbilar', '<p>Allt om däck.</p>', now()->subDays(3));
        $newer = $this->published($superblog, 'Ny laddstolpe', '<p>Bra vinterdäck behövs.</p>', now()->subDay());
        $this->published($superblog, 'Annat ämne', '<p>Inget här.</p>', now());

        $response = $this->get(route('public.superblogs.search', [$superblog, 'q' => '  vinterdäck ']))
            ->assertOk()
            ->assertSee('<meta name="robots" content="noindex, follow">', false)
            ->assertSee('2 träffar', false)
            ->assertSeeInOrder([$older->title, $newer->title])
            ->assertDontSee('Annat ämne');

        $this->assertSame('vinterdäck', $response->viewData('query'));
    }

    public function test_every_word_must_match_and_drafts_and_later_edits_are_not_searched(): void
    {
        $superblog = $this->magazine();
        $article = $this->published($superblog, 'Elbil i kyla', '<p>Batteriet tappar.</p>', now());
        $article->update(['title' => 'Hemlig utkastrubrik']);
        $superblog->articles()->create([
            'title' => 'Elbil utkast', 'slug' => 'utkast', 'content' => '<p>Kyla.</p>', 'source_type' => 'manual', 'status' => 'draft',
        ]);

        $this->get(route('public.superblogs.search', [$superblog, 'q' => 'elbil kyla']))->assertSee('1 träff', false)->assertSee('Elbil i kyla');
        $this->get(route('public.superblogs.search', [$superblog, 'q' => 'elbil sommar']))->assertSee('Inga artiklar hittades');
        $this->get(route('public.superblogs.search', [$superblog, 'q' => 'utkast']))->assertSee('Inga artiklar hittades');
    }

    public function test_short_searches_and_like_wildcards_find_nothing(): void
    {
        $superblog = $this->magazine();
        $this->published($superblog, 'Rubrik', '<p>Text.</p>', now());

        $this->get(route('public.superblogs.search', [$superblog, 'q' => 'a']))->assertOk()->assertViewHas('results', null)->assertSee('Skriv minst 2 tecken');
        $this->get(route('public.superblogs.search', [$superblog, 'q' => '%%']))->assertSee('Inga artiklar hittades');
        $this->get(route('public.superblogs.search', [$superblog, 'q' => ['array']]))->assertOk()->assertViewHas('query', '');
    }

    public function test_the_header_links_to_search_and_an_unpublished_magazine_has_none(): void
    {
        $superblog = $this->magazine();

        $this->get(route('public.superblogs.show', $superblog))
            ->assertSee('href="'.route('public.superblogs.search', $superblog).'"', false);

        $superblog->update(['status' => 'draft']);
        $this->get(route('public.superblogs.search', [$superblog, 'q' => 'rubrik']))->assertNotFound();
    }

    public function test_it_finds_articles_by_their_sources_and_links(): void
    {
        $superblog = $this->magazine();
        $feed = $superblog->rssSources()->create(['name' => 'Skogsnytt', 'url' => 'https://feeds.skogsnytt.test/rss.xml', 'is_active' => true]);
        $item = $feed->rssItems()->create(['title' => 'Originalrubrik om ekar', 'url' => 'https://news.example.test/ek-story', 'content' => 'Text.']);
        $rss = $superblog->articles()->create([
            'rss_item_id' => $item->getKey(), 'title' => 'Omskriven rubrik', 'slug' => 'omskriven', 'content' => '<p>Text.</p>',
            'source_type' => 'rss', 'status' => 'draft', 'is_selected_for_publication' => true, 'published_at' => now(),
        ]);
        app(ArticlePublicationSnapshot::class)->publish($rss);

        $manual = $superblog->articles()->create([
            'title' => 'Manuell artikel', 'slug' => 'manuell', 'content' => '<p>Text.</p>', 'source_type' => 'manual',
            'status' => 'draft', 'is_selected_for_publication' => true, 'published_at' => now(),
        ]);
        $manual->articleLinks()->create(['type' => 'brand', 'url' => 'https://www.vaning18.se/', 'anchor_text' => 'Våningen']);
        $manual->articleLinks()->create(['type' => 'product', 'url' => 'https://kund.test/sko', 'anchor_text' => 'Bästa skorna']);
        app(ArticlePublicationSnapshot::class)->publish($manual->fresh());

        $search = fn (string $q) => $this->get(route('public.superblogs.search', [$superblog, 'q' => $q]));

        // RSS: the feed's name and address, the original headline and address.
        foreach (['skogsnytt', 'ekar', 'ek-story'] as $q) {
            $search($q)->assertSee('1 träff', false)->assertSee('Omskriven rubrik');
        }
        // Manual: the brand link and the customer links, by address and by link text.
        foreach (['vaning18', 'kund.test', 'skorna'] as $q) {
            $search($q)->assertSee('1 träff', false)->assertSee('Manuell artikel');
        }

        // The preview of an offline magazine searches the saved links.
        $manual->articleLinks()->where('type', 'brand')->update(['url' => 'https://annan.test/']);
        $superblog->update(['status' => 'draft']);
        $preview = fn (string $q) => $this->actingAs($this->admin)->get(route('admin.superblogs.preview.search', [$superblog, 'q' => $q]));
        $preview('annan.test')->assertSee('Manuell artikel');
        $preview('vaning18')->assertSee('Inga artiklar hittades');
        $preview('skogsnytt')->assertSee('Omskriven rubrik');
    }

    public function test_the_preview_searches_what_it_shows_and_needs_access(): void
    {
        $superblog = $this->magazine();
        $superblog->update(['status' => 'draft']);
        $selected = $superblog->articles()->create([
            'title' => 'Vald elbil', 'slug' => 'vald', 'content' => '<p>Kyla.</p>', 'source_type' => 'manual',
            'status' => 'draft', 'is_selected_for_publication' => true,
        ]);
        $superblog->articles()->create([
            'title' => 'Ej vald elbil', 'slug' => 'ej-vald', 'content' => '<p>Kyla.</p>', 'source_type' => 'manual',
            'status' => 'draft', 'is_selected_for_publication' => false,
        ]);
        $url = route('admin.superblogs.preview.search', [$superblog, 'q' => 'elbil']);

        $this->get($url)->assertRedirect();

        $this->actingAs($this->admin)->get(route('admin.superblogs.preview', $superblog))
            ->assertSee('href="'.route('admin.superblogs.preview.search', $superblog).'"', false);
        $this->actingAs($this->admin)->get($url)
            ->assertOk()
            ->assertHeader('X-Robots-Tag', 'noindex, nofollow')
            ->assertSee('1 träff', false)
            ->assertSee('href="'.route('admin.superblogs.preview.article', [$superblog, $selected]).'"', false)
            ->assertDontSee('Ej vald elbil');

        // A published magazine's preview searches the published version, like the public page.
        $published = $this->published($superblog, 'Publicerad elbil', '<p>Text.</p>', now());
        $published->update(['title' => 'Ändrad rubrik']);
        $superblog->update(['status' => 'published']);
        $this->actingAs($this->admin)->get($url)->assertSee('Publicerad elbil')->assertDontSee('Vald elbil')->assertDontSee('Ändrad rubrik');
    }

    private function magazine(): Superblog
    {
        $this->admin = $this->makeUser(approved: true, superAdmin: true);
        $superblog = $this->makeSuperblog($this->admin);
        $superblog->update(['name' => 'Tidningen', 'status' => 'published', 'domain' => 'tidningen.test']);

        return $superblog;
    }

    private function published(Superblog $superblog, string $title, string $content, $publishedAt): Article
    {
        $article = $superblog->articles()->create([
            'title' => $title, 'slug' => str($title)->slug(), 'content' => $content, 'source_type' => 'manual',
            'status' => 'draft', 'is_selected_for_publication' => true, 'published_at' => $publishedAt,
        ]);
        app(ArticlePublicationSnapshot::class)->publish($article);

        return $article->fresh();
    }
}
