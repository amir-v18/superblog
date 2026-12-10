<?php

namespace Tests\Feature;

use App\Models\Article;
use App\Models\Superblog;
use App\Models\User;
use App\Support\ArticleContentDocument;
use App\Support\Theme;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Str;
use Tests\Concerns\CreatesPublishedArticleSnapshots;
use Tests\Concerns\CreatesSuperblogs;
use Tests\TestCase;

/**
 * The Rutor front page: the lead story with four tiles beside it, "Mest lästa" in a dark band and the rest as
 * tiles. Real articles fill the slots in date order, stand-ins only appear in the admin preview, and nothing
 * is ever made up.
 */
class RutorFrontPageTest extends TestCase
{
    use CreatesPublishedArticleSnapshots, CreatesSuperblogs, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        // Until the template is in config/templates.php, the test adds it the same way.
        config(['templates.list.template-rutor' => [
            'name' => 'Rutor',
            'description' => 'Rutnät',
            'theme' => 'neutral',
            'site' => 'templates.rutor',
            'article_view' => 'templates.rutor.article',
        ]]);
    }

    public function test_articles_fill_the_lead_the_tiles_and_the_rest_in_order(): void
    {
        [$admin, $superblog] = $this->rutorMagazine('published');
        foreach (range(1, 9) as $number) {
            $this->makeArticle($superblog, "Story {$number}", Carbon::parse('2026-12-09 14:00')->subMinutes($number));
        }
        $this->makeArticle($superblog, 'Unselected story', now(), selected: false);

        $html = $this->preview($admin, $superblog);
        $top = $this->part($html, '<section aria-label="Förstasidan"');
        $more = $this->part($html, '<section aria-labelledby="more-heading"');

        $lead = $this->part($top, '<article class="group/card relative flex flex-col overflow-hidden bg-deep');
        $this->assertStringContainsString('Story 1</a>', $lead);
        // The lead story shows its introduction: the first paragraph of the article.
        $this->assertStringContainsString('Story 1 content.</p>', $lead);
        $this->assertStringContainsString('col-span-2 row-span-2', $lead);

        $this->assertTrue($this->inOrder($top, ['Story 1<', 'Story 2<', 'Story 3<', 'Story 4<', 'Story 5<']));
        $this->assertSame(5, substr_count($top, '<article'));
        $this->assertTrue($this->inOrder($more, ['Story 6<', 'Story 7<', 'Story 8<', 'Story 9<']));
        $this->assertSame(4, substr_count($more, '<article'));
        $this->assertStringContainsString('grid grid-cols-4', $more);

        // Every slot is taken, so no stand-ins are left.
        foreach (['Här visas din första artikel', 'Tid · Författare', 'Manuella artiklar visas här'] as $standIn) {
            $this->assertStringNotContainsString($standIn, $html);
        }
        $this->assertStringNotContainsString('Unselected story', $html);

        // The magazine name is the single H1 and appears in the footer too; the lead story is an H2.
        $this->assertSame(1, substr_count($html, '<h1'));
        $this->assertSame(1, substr_count($lead, '<h2'));
        $this->assertSame(3, substr_count($html, 'data-live-name'));

        $story1 = Article::where('title', 'Story 1')->firstOrFail();
        $this->assertStringContainsString('href="'.route('admin.superblogs.preview.article', [$superblog, $story1]).'"', $lead);
        $this->assertNothingIsMadeUp($html);
    }

    public function test_the_ticker_runs_as_a_colored_band_on_page_one(): void
    {
        [$admin, $superblog] = $this->rutorMagazine('published');
        $this->makeArticle($superblog, 'Ticker story', now()->subMinute());

        $ticker = $this->part($this->preview($admin, $superblog), '<section aria-labelledby="ticker-heading"');

        $this->assertStringContainsString('bg-primary text-paper', $ticker);
        $this->assertStringContainsString('Ticker story<', $ticker);
    }

    public function test_most_read_lists_the_newest_published_manual_articles_numbered(): void
    {
        [$admin, $superblog] = $this->rutorMagazine('published');
        foreach (range(1, 6) as $number) {
            $this->makeArticle($superblog, "Manual {$number}", Carbon::parse('2026-12-09 14:00')->subMinutes($number));
        }
        $this->makeArticle($superblog, 'RSS story', now(), source: 'rss');

        $mostRead = $this->part($this->preview($admin, $superblog), '<section aria-labelledby="most-read-heading"');

        $this->assertStringContainsString('Mest lästa artiklar just nu', $mostRead);
        $this->assertStringContainsString('bg-deep text-paper', $mostRead);
        $this->assertStringContainsString('<ol class="mt-6 grid grid-cols-5', $mostRead);
        $this->assertTrue($this->inOrder($mostRead, ['>1<', 'Manual 1<', '>2<', 'Manual 2<', '>5<', 'Manual 5<']));
        $this->assertSame(5, substr_count($mostRead, '<li'));
        $this->assertStringNotContainsString('Manual 6', $mostRead);
        $this->assertStringNotContainsString('RSS story', $mostRead);
    }

    public function test_most_read_explains_itself_when_there_are_articles_but_no_manual_ones(): void
    {
        [$admin, $superblog] = $this->rutorMagazine('published');
        $this->makeArticle($superblog, 'RSS story', now(), source: 'rss');

        $this->assertStringContainsString('Manuella artiklar visas här när de publiceras.', $this->preview($admin, $superblog));
        $this->assertStringContainsString('De mest lästa artiklarna visas här snart.', $this->publicPage($superblog));
    }

    public function test_an_empty_magazine_shows_only_stand_ins_in_the_preview(): void
    {
        [$admin, $superblog] = $this->rutorMagazine('draft');

        $html = $this->preview($admin, $superblog);

        $this->assertStringContainsString('Här visas din första artikel', $html);
        $this->assertStringContainsString('Huvudbild', $html);
        // Four tiles beside the lead story and four below it.
        $this->assertSame(8, substr_count($html, 'Tid · Författare'));
        // Five numbered columns in "Mest lästa", each with two grey lines.
        $this->assertSame(10, substr_count($this->part($html, '<section aria-labelledby="most-read-heading"'), 'bg-paper/20"></div>'));
        $this->assertStringContainsString('Publicerade manuella artiklar rullar här.', $html);
        $this->assertSame(1, substr_count($html, 'data-ad-slot'));
        $this->assertSame(1, substr_count($html, '<h1'));
        $this->assertStringContainsString('data-admin-preview-superblog-id="'.$superblog->getKey().'"', $html);
        $this->assertNothingIsMadeUp($html);
    }

    public function test_the_live_page_leaves_out_every_stand_in_and_empty_slot(): void
    {
        [, $superblog] = $this->rutorMagazine('published');

        $empty = $this->publicPage($superblog);
        $this->assertStringNotContainsString('aria-label="Förstasidan"', $empty);
        $this->assertStringNotContainsString('more-heading', $empty);
        $this->assertStringContainsString('De mest lästa artiklarna visas här snart.', $empty);

        $this->makeArticle($superblog, 'Only story', now()->subMinute(), source: 'rss');
        $html = $this->publicPage($superblog);

        $this->assertStringContainsString('Only story</a>', $html);
        // Alone, the lead story takes the whole width and no empty tiles follow it.
        $this->assertStringContainsString('col-span-full', $html);
        $this->assertSame(1, substr_count($html, '<article'));
        foreach (['Här visas din första artikel', 'Tid · Författare', 'Huvudbild', 'data-ad-slot', 'ticker-heading', 'data-preview-edit-link', 'data-admin-preview-superblog-id', '<meta name="robots"'] as $absent) {
            $this->assertStringNotContainsString($absent, $html);
        }
        $this->assertNothingIsMadeUp($html);
    }

    public function test_later_pages_show_only_tiles_and_page_links(): void
    {
        [$admin, $superblog] = $this->rutorMagazine('published');
        foreach (range(1, 11) as $number) {
            $this->makeArticle($superblog, "Story {$number}", Carbon::parse('2026-12-09 14:00')->subMinutes($number), source: 'rss');
        }

        $first = $this->publicPage($superblog);
        $this->assertStringContainsString('<nav aria-label="Sidor"', $first);
        $this->assertStringContainsString('aria-label="Sida 2"', $first);

        $html = $this->get(route('public.superblogs.show', [$superblog, 'sida' => 2]))->assertOk()->getContent();
        $older = $this->part($html, '<section aria-labelledby="older-heading"');

        $this->assertTrue($this->inOrder($older, ['Story 10<', 'Story 11<']));
        $this->assertSame(2, substr_count($older, '<article'));
        $this->assertStringContainsString('Äldre artiklar', $older);
        $this->assertStringContainsString('– Sida 2</title>', $html);
        $this->assertStringContainsString('<nav aria-label="Sidor"', $html);
        $this->assertSame(1, substr_count($html, '<h1'));
        foreach (['ticker-heading', 'most-read-heading', 'Förstasidan', 'data-ad-slot'] as $absent) {
            $this->assertStringNotContainsString($absent, $html);
        }

        $preview = $this->actingAs($admin)->get(route('admin.superblogs.preview', [$superblog, 'sida' => 2]))->assertOk()->getContent();
        $this->assertStringNotContainsString('data-ad-slot', $preview);
        $this->assertStringNotContainsString('Tid · Författare', $preview);
    }

    public function test_a_long_magazine_name_can_break_in_the_heading_and_the_footer(): void
    {
        [, $superblog] = $this->rutorMagazine('published');
        $superblog->update(['name' => str_repeat('Långtnamnutanmellanrum', 6)]);

        $html = $this->publicPage($superblog);

        $this->assertMatchesRegularExpression('/<h1 class="[^"]*wrap-anywhere[^"]*"><span data-live-name>/', $html);
        $this->assertMatchesRegularExpression('/<p class="[^"]*wrap-anywhere[^"]*"><span data-live-name>/', $html);
        $this->assertMatchesRegularExpression('/<small class="[^"]*wrap-anywhere[^"]*">/', $html);
    }

    public function test_the_live_page_and_the_preview_show_the_published_introduction_not_a_later_draft(): void
    {
        [$admin, $superblog] = $this->rutorMagazine('published');
        $article = $this->makeArticle($superblog, 'Published story', now()->subMinute());
        $this->storeIntroduction($article, 'Den publicerade ingressen.');
        $this->snapshotPublishedArticle($article->fresh());
        $this->storeIntroduction($article->fresh(), 'Ett opublicerat utkast.');
        // The working version really holds the draft, so the page below has a draft it could wrongly show.
        $this->assertStringContainsString('opublicerat utkast', $article->fresh()->content);

        foreach ([$this->publicPage($superblog), $this->preview($admin, $superblog)] as $html) {
            $lead = $this->part($html, '<article class="group/card relative flex flex-col overflow-hidden bg-deep');
            $this->assertStringContainsString('Den publicerade ingressen.</p>', $lead);
            $this->assertStringNotContainsString('opublicerat utkast', $html);
        }
    }

    public function test_every_theme_draws_the_page(): void
    {
        [$admin, $superblog] = $this->rutorMagazine('published');
        $this->makeArticle($superblog, 'Themed story', now()->subMinute());

        // Without a saved theme the template's own theme is used.
        $this->assertStringContainsString('data-theme="neutral"', $this->publicPage($superblog));

        foreach (Theme::NAMES as $theme) {
            $superblog->update(['settings' => ['theme' => ['name' => $theme]]]);

            $this->assertStringContainsString('data-theme="'.$theme.'"', $this->publicPage($superblog));
            $this->assertStringContainsString('data-theme="'.$theme.'"', $this->preview($admin, $superblog));
        }
    }

    /** @return array{User, Superblog} */
    private function rutorMagazine(string $status): array
    {
        $admin = $this->makeUser(approved: true, superAdmin: true);
        $superblog = $this->makeSuperblog($admin);
        $superblog->template->forceFill(['seed_key' => 'template-rutor'])->save();
        $superblog->update(['status' => $status, 'domain' => 'rutor.test']);

        return [$admin, $superblog];
    }

    private function makeArticle(Superblog $superblog, string $title, ?Carbon $publishedAt, string $status = 'published', bool $selected = true, string $source = 'manual'): Article
    {
        $article = $superblog->articles()->create([
            'title' => $title,
            'slug' => Str::slug($title),
            'content' => "<p>{$title} content.</p>",
            'source_type' => $source,
            'status' => $status,
            'is_selected_for_publication' => $selected,
            'published_at' => $publishedAt,
            'created_at' => $publishedAt ?? now(),
        ]);

        return $this->snapshotPublishedArticle($article);
    }

    private function storeIntroduction(Article $article, string $introduction): void
    {
        app(ArticleContentDocument::class)->storeOn($article, ['version' => 1, 'blocks' => [
            ['id' => (string) Str::uuid(), 'type' => 'introduction', 'runs' => [['text' => $introduction]]],
        ]]);
        $article->save();
    }

    private function preview(User $admin, Superblog $superblog): string
    {
        return $this->actingAs($admin)->get(route('admin.superblogs.preview', $superblog))
            ->assertOk()
            ->assertViewIs('templates.rutor.home')
            ->getContent();
    }

    private function publicPage(Superblog $superblog): string
    {
        return $this->get(route('public.superblogs.show', $superblog))
            ->assertOk()
            ->assertViewIs('templates.rutor.home')
            ->getContent();
    }

    /** One part of the page, from its opening tag to the matching closing tag of the same name. */
    private function part(string $html, string $opening): string
    {
        $tag = substr(strtok($opening, ' '), 1);
        $this->assertSame(1, preg_match('#'.preg_quote($opening, '#').'.*?</'.$tag.'>#s', $html, $match), "Missing {$opening}");

        return $match[0];
    }

    /** @param  list<string>  $needles */
    private function inOrder(string $haystack, array $needles): bool
    {
        $position = -1;
        foreach ($needles as $needle) {
            $next = strpos($haystack, $needle);
            if ($next === false || $next <= $position) {
                return false;
            }
            $position = $next;
        }

        return true;
    }

    private function assertNothingIsMadeUp(string $html): void
    {
        // No reader accounts, sections, search or quotes exist, so none of them may appear.
        foreach (['data-account-link', 'Logga in', 'Prenumerera', 'Sök', 'Kategori', 'min läsning', 'Foto:'] as $absent) {
            $this->assertStringNotContainsString($absent, $html);
        }
    }
}
