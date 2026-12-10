<?php

namespace Tests\Feature;

use App\Models\Article;
use App\Models\Superblog;
use App\Models\User;
use App\Support\ArticleContentDocument;
use App\Support\ArticlePage;
use App\Support\Theme;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Str;
use Tests\Concerns\CreatesPublishedArticleSnapshots;
use Tests\Concerns\CreatesSuperblogs;
use Tests\TestCase;

/**
 * The Inredning front page: a centred lead story with its picture and a narrow column, three numbered stories,
 * "Mest lästa" on a dark band and the rest as cards. Real articles fill the slots in date order, stand-ins only
 * appear in the admin preview, and nothing is ever made up.
 */
class InredningFrontPageTest extends TestCase
{
    use CreatesPublishedArticleSnapshots, CreatesSuperblogs, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        // Until the template is in config/templates.php, the test adds it the same way.
        config(['templates.list.template-inredning' => [
            'name' => 'Inredning',
            'description' => 'Salong',
            'theme' => 'papper',
            'site' => 'templates.inredning',
            'article_view' => 'templates.inredning.article',
        ]]);
    }

    public function test_articles_fill_the_lead_the_next_stories_and_the_rest_in_order(): void
    {
        [$admin, $superblog] = $this->inredningMagazine('published');
        foreach (range(1, 9) as $number) {
            $this->makeArticle($superblog, "Story {$number}", Carbon::parse('2026-12-09 14:00')->subMinutes($number), source: 'rss');
        }
        $this->makeArticle($superblog, 'Unselected story', now(), selected: false);

        $html = $this->preview($admin, $superblog);
        $lead = $this->part($html, '<article aria-label="Huvudartikel"');
        $next = $this->part($html, '<section aria-labelledby="next-heading"');
        $more = $this->part($html, '<section aria-labelledby="more-heading"');

        // The lead title is large and centred, with the introduction in italics below it.
        $this->assertStringContainsString('Story 1</a>', $lead);
        $this->assertMatchesRegularExpression('#<p class="[^"]*italic[^"]*">Story 1 content\.</p>#', $lead);
        $this->assertSame(1, substr_count($lead, '<h2'));

        // One large and two smaller stories, numbered 01–03.
        $this->assertTrue($this->inOrder($next, ['>01<', 'Story 2<', '>02<', 'Story 3<', '>03<', 'Story 4<']));
        $this->assertSame(3, substr_count($next, '<article'));

        // No article on the page is left out: the five others follow "Mest lästa" without a heading on screen,
        // also in the preview.
        $this->assertTrue($this->inOrder($html, ['most-read-heading', 'more-heading']));
        $this->assertStringContainsString('<h2 id="more-heading" class="sr-only">Fler artiklar</h2>', $more);
        $this->assertTrue($this->inOrder($more, ['Story 5<', 'Story 6<', 'Story 7<', 'Story 8<', 'Story 9<']));
        $this->assertSame(5, substr_count($more, '<article'));

        foreach (['Här visas din första artikel', 'Tid · Författare'] as $standIn) {
            $this->assertStringNotContainsString($standIn, $html);
        }
        // Every story here is an RSS article, so "Mest lästa" (manual articles only) tells staff why it is empty.
        $this->assertStringContainsString('Manuella artiklar visas här när de publiceras.', $html);
        $this->assertStringNotContainsString('Unselected story', $html);
        $this->assertSame(1, substr_count($html, '<h1'));
        $this->assertSame(3, substr_count($html, 'data-live-name'));

        $story1 = Article::where('title', 'Story 1')->firstOrFail();
        $this->assertStringContainsString('href="'.route('admin.superblogs.preview.article', [$superblog, $story1]).'"', $lead);
        $this->assertNothingIsMadeUp($html);
    }

    public function test_every_picture_belongs_to_its_article_and_leads_to_it(): void
    {
        [, $superblog] = $this->inredningMagazine('published');
        foreach (range(1, 5) as $number) {
            $this->makeArticle($superblog, "Story {$number}", Carbon::parse('2026-12-09 14:00')->subMinutes($number), source: 'rss');
        }
        $first = Article::where('title', 'Story 1')->firstOrFail();
        $first->image()->create(['path' => 'articles/'.$first->getKey().'/cover.jpg', 'filename' => 'cover.jpg', 'mime_type' => 'image/jpeg', 'alt_text' => 'Ett ljust vardagsrum']);
        $this->snapshotPublishedArticle($first->fresh());

        $html = $this->publicPage($superblog);
        $lead = $this->part($html, '<article aria-label="Huvudartikel"');

        // The picture sits in the lead story itself, whose title link covers the whole story: one link, to the article.
        $this->assertStringContainsString('alt="Ett ljust vardagsrum"', $lead);
        $this->assertSame(1, substr_count($lead, '<a '));
        $this->assertStringContainsString('href="'.ArticlePage::url($superblog, $first->fresh(), false).'"', $lead);
        $this->assertStringContainsString('after:absolute after:inset-0', $lead);
        $this->assertStringContainsString('class="group/card relative pb-6"', $lead);

        // The same holds for every card with a picture: one link each, covering the card.
        foreach ([$this->part($html, '<section aria-labelledby="next-heading"'), $this->part($html, '<section aria-labelledby="more-heading"')] as $section) {
            preg_match_all('#<article class="group/card relative.*?</article>#s', $section, $cards);
            $this->assertNotEmpty($cards[0]);
            foreach ($cards[0] as $card) {
                $this->assertSame(1, substr_count($card, '<a '));
                $this->assertStringContainsString('after:absolute after:inset-0', $card);
            }
        }
    }

    public function test_the_ticker_and_the_framed_ad_slot_are_on_page_one(): void
    {
        [$admin, $superblog] = $this->inredningMagazine('published');
        $this->makeArticle($superblog, 'Ticker story', now()->subMinute());

        $html = $this->preview($admin, $superblog);

        $this->assertStringContainsString('Ticker story<', $this->part($html, '<section aria-labelledby="ticker-heading"'));
        $this->assertMatchesRegularExpression('#<aside aria-label="Annons" class="flex justify-center border-y border-ink bg-pale p-3 md:p-5 [^"]*">#', $html);
        $this->assertSame(1, substr_count($html, 'data-ad-slot'));
        $this->assertStringNotContainsString('data-ad-slot', $this->publicPage($superblog));
    }

    public function test_most_read_is_a_numbered_list_on_the_dark_band(): void
    {
        [$admin, $superblog] = $this->inredningMagazine('published');
        foreach (range(1, 6) as $number) {
            $this->makeArticle($superblog, "Manual {$number}", Carbon::parse('2026-12-09 14:00')->subMinutes($number));
        }
        $this->makeArticle($superblog, 'RSS story', now(), source: 'rss');

        $mostRead = $this->part($this->preview($admin, $superblog), '<section aria-labelledby="most-read-heading"');

        $this->assertStringContainsString('bg-deep', $mostRead);
        $this->assertStringContainsString('Mest lästa artiklar just nu', $mostRead);
        $this->assertTrue($this->inOrder($mostRead, ['>01<', 'Manual 1<', '>02<', 'Manual 2<', '>05<', 'Manual 5<']));
        $this->assertSame(5, substr_count($mostRead, '<li'));
        $this->assertStringNotContainsString('Manual 6', $mostRead);
        $this->assertStringNotContainsString('RSS story', $mostRead);
    }

    public function test_most_read_explains_itself_when_there_are_articles_but_no_manual_ones(): void
    {
        [$admin, $superblog] = $this->inredningMagazine('published');
        $this->makeArticle($superblog, 'RSS story', now(), source: 'rss');

        $this->assertStringContainsString('Manuella artiklar visas här när de publiceras.', $this->preview($admin, $superblog));
        $this->assertStringContainsString('De mest lästa artiklarna visas här snart.', $this->publicPage($superblog));
    }

    public function test_an_empty_magazine_shows_only_stand_ins_in_the_preview(): void
    {
        [$admin, $superblog] = $this->inredningMagazine('draft');

        $html = $this->preview($admin, $superblog);

        $this->assertStringContainsString('Här visas din första artikel', $html);
        $this->assertStringContainsString('Huvudbild', $html);
        // Three next stories and a row of three cards.
        $this->assertSame(6, substr_count($html, 'Tid · Författare'));
        $mostRead = $this->part($html, '<section aria-labelledby="most-read-heading"');
        $this->assertSame(5, substr_count($mostRead, 'bg-paper/20'));
        $this->assertStringNotContainsString('<a ', $mostRead);
        $this->assertStringContainsString('Publicerade manuella artiklar rullar här.', $html);
        $this->assertSame(1, substr_count($html, 'data-ad-slot'));
        $this->assertSame(1, substr_count($html, '<h1'));
        $this->assertStringContainsString('data-admin-preview-superblog-id="'.$superblog->getKey().'"', $html);
        $this->assertNothingIsMadeUp($html);
    }

    public function test_the_live_page_leaves_out_every_stand_in_and_empty_slot(): void
    {
        [, $superblog] = $this->inredningMagazine('published');

        $empty = $this->publicPage($superblog);
        foreach (['Huvudartikel', 'next-heading', 'more-heading'] as $absent) {
            $this->assertStringNotContainsString($absent, $empty);
        }
        $this->assertStringContainsString('De mest lästa artiklarna visas här snart.', $empty);

        $this->makeArticle($superblog, 'Only story', now()->subMinute(), source: 'rss');
        $html = $this->publicPage($superblog);

        $this->assertStringContainsString('Only story</a>', $html);
        foreach (['next-heading', 'more-heading', 'Här visas din första artikel', 'Tid · Författare', 'Huvudbild', 'data-ad-slot', 'ticker-heading', 'data-preview-edit-link', 'data-admin-preview-superblog-id', '<meta name="robots"', 'repeating-linear-gradient'] as $absent) {
            $this->assertStringNotContainsString($absent, $html);
        }
        $this->assertNothingIsMadeUp($html);
    }

    public function test_every_page_holds_up_to_nine_articles_with_page_links_as_in_the_other_templates(): void
    {
        [, $superblog] = $this->inredningMagazine('published');
        // RSS articles, so none of them also appears in "Mest lästa" or the ticker (manual articles only).
        foreach (range(1, 20) as $number) {
            $this->makeArticle($superblog, "Story {$number}", Carbon::parse('2026-12-09 14:00')->subMinutes($number), source: 'rss');
        }
        $pages = [1 => range(1, 9), 2 => range(10, 18), 3 => [19, 20]];

        foreach (['template-modern', 'template-classic', 'template-rutor', 'template-aventyr', 'template-inredning'] as $templateKey) {
            $superblog->template->forceFill(['seed_key' => $templateKey])->save();

            foreach ($pages as $page => $numbers) {
                $html = $this->get(route('public.superblogs.show', [$superblog, 'sida' => $page]))->assertOk()->getContent();

                foreach (range(1, 20) as $number) {
                    $expected = in_array($number, $numbers, true) ? 1 : 0;
                    $this->assertSame($expected, substr_count($html, ">Story {$number}<"), "{$templateKey} page {$page} Story {$number}");
                }
                $this->assertStringContainsString('<nav aria-label="Sidor"', $html, "{$templateKey} page {$page}");
                $this->assertStringContainsString('<span aria-current="page" class="', $html, "{$templateKey} page {$page}");
            }

            $this->get(route('public.superblogs.show', [$superblog, 'sida' => 4]))->assertNotFound();
        }

        // Inredning's later pages are one plain set of cards, without the front page's slots.
        $older = $this->part($this->get(route('public.superblogs.show', [$superblog, 'sida' => 2]))->getContent(), '<section aria-labelledby="older-heading"');
        $this->assertSame(9, substr_count($older, '<article'));
        $this->assertStringContainsString('grid grid-cols-3', $older);
        $this->assertStringContainsString('Äldre artiklar', $older);

        // Exactly nine articles fit on one page, so there are no page links.
        $superblog->articles()->whereIn('title', array_map(fn (int $number): string => "Story {$number}", range(10, 20)))->delete();
        $this->assertStringNotContainsString('<nav aria-label="Sidor"', $this->publicPage($superblog));
    }

    public function test_a_long_magazine_name_can_break_in_the_heading_and_the_footer(): void
    {
        [, $superblog] = $this->inredningMagazine('published');
        $superblog->update(['name' => str_repeat('Långtnamnutanmellanrum', 6)]);

        $html = $this->publicPage($superblog);

        $this->assertMatchesRegularExpression('/<h1 class="[^"]*wrap-anywhere[^"]*"><span data-live-name>/', $html);
        $this->assertMatchesRegularExpression('/<p class="[^"]*wrap-anywhere[^"]*"><span data-live-name>/', $html);
        $this->assertMatchesRegularExpression('/<small class="[^"]*wrap-anywhere[^"]*">/', $html);
    }

    public function test_the_live_page_and_the_preview_show_the_published_introduction_not_a_later_draft(): void
    {
        [$admin, $superblog] = $this->inredningMagazine('published');
        $article = $this->makeArticle($superblog, 'Published story', now()->subMinute());
        $this->storeIntroduction($article, 'Den publicerade ingressen.');
        $this->snapshotPublishedArticle($article->fresh());
        $this->storeIntroduction($article->fresh(), 'Ett opublicerat utkast.');
        // The working version really holds the draft, so the page below has a draft it could wrongly show.
        $this->assertStringContainsString('opublicerat utkast', $article->fresh()->content);

        foreach ([$this->publicPage($superblog), $this->preview($admin, $superblog)] as $html) {
            $this->assertStringContainsString('Den publicerade ingressen.</p>', $this->part($html, '<article aria-label="Huvudartikel"'));
            $this->assertStringNotContainsString('opublicerat utkast', $html);
        }
    }

    public function test_every_theme_draws_the_page(): void
    {
        [$admin, $superblog] = $this->inredningMagazine('published');
        $this->makeArticle($superblog, 'Themed story', now()->subMinute());

        // Without a saved theme the template's own theme is used.
        $this->assertStringContainsString('data-theme="papper"', $this->publicPage($superblog));

        foreach (Theme::NAMES as $theme) {
            $superblog->update(['settings' => ['theme' => ['name' => $theme]]]);

            $this->assertStringContainsString('data-theme="'.$theme.'"', $this->publicPage($superblog));
            $this->assertStringContainsString('data-theme="'.$theme.'"', $this->preview($admin, $superblog));
        }
    }

    /** @return array{User, Superblog} */
    private function inredningMagazine(string $status): array
    {
        $admin = $this->makeUser(approved: true, superAdmin: true);
        $superblog = $this->makeSuperblog($admin);
        $superblog->template->forceFill(['seed_key' => 'template-inredning'])->save();
        $superblog->update(['status' => $status, 'domain' => 'inredning.test']);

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
            ->assertViewIs('templates.inredning.home')
            ->getContent();
    }

    private function publicPage(Superblog $superblog): string
    {
        return $this->get(route('public.superblogs.show', $superblog))
            ->assertOk()
            ->assertViewIs('templates.inredning.home')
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
        // No volume or issue numbers, tagline, sections, photo credits, quotes, newsletter, social links or reader
        // accounts exist, so none of them may appear.
        foreach (['data-account-link', 'Logga in', 'Prenumerera', 'Vol.', 'No.', 'Foto', 'Photographs', 'Advertisement', 'Instagram', 'Editor', '“'] as $absent) {
            $this->assertStringNotContainsString($absent, $html);
        }
    }
}
