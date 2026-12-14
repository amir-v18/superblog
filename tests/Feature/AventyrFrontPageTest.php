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
 * The Äventyr front page: a cover story, three latest stories, two large stories on a dark band, "Mest lästa"
 * beside a picture and the rest as cards. Real articles fill the slots in date order, stand-ins only appear in
 * the admin preview, and nothing is ever made up.
 */
class AventyrFrontPageTest extends TestCase
{
    use CreatesPublishedArticleSnapshots, CreatesSuperblogs, RefreshDatabase;

    public function test_articles_fill_the_cover_the_latest_the_large_stories_and_the_rest_in_order(): void
    {
        [$admin, $superblog] = $this->aventyrMagazine('published');
        foreach (range(1, 9) as $number) {
            $this->makeArticle($superblog, "Story {$number}", Carbon::parse('2026-12-09 14:00')->subMinutes($number), source: 'rss');
        }
        $this->makeArticle($superblog, 'Unselected story', now(), selected: false);

        $html = $this->preview($admin, $superblog);
        $cover = $this->part($html, '<section aria-label="Omslagsartikel"');
        $latest = $this->part($html, '<section aria-labelledby="latest-heading"');
        $large = $this->part($html, '<section aria-labelledby="large-heading"');
        $more = $this->part($html, '<section aria-labelledby="more-heading"');

        $this->assertStringContainsString('Story 1</a>', $cover);
        $this->assertStringContainsString('Story 1 content.</p>', $cover);
        $this->assertSame(1, substr_count($cover, '<h2'));

        // Three tall cards numbered 01–03; the middle one sits lower.
        $this->assertTrue($this->inOrder($latest, ['>01<', 'Story 2<', '>02<', 'Story 3<', '>03<', 'Story 4<']));
        $this->assertSame(3, substr_count($latest, '<article'));
        $this->assertSame(1, substr_count($latest, 'min-[761px]:mt-20'));
        $this->assertTrue($this->inOrder($latest, ['Story 2<', 'min-[761px]:mt-20', 'Story 3<']));

        // Two large cards on the dark band; the second one sits lower.
        $this->assertStringContainsString('bg-deep', $large);
        $this->assertTrue($this->inOrder($large, ['Story 5<', 'min-[761px]:mt-24', 'Story 6<']));
        $this->assertSame(2, substr_count($large, '<article'));

        // No article on the page is left out: the rest follow "Mest lästa" in the same cards, with a heading for
        // screen readers only.
        $this->assertTrue($this->inOrder($html, ['most-read-heading', 'more-heading']));
        $this->assertStringContainsString('<h2 id="more-heading" class="sr-only">Fler artiklar</h2>', $more);
        $this->assertTrue($this->inOrder($more, ['Story 7<', 'Story 8<', 'Story 9<']));
        $this->assertSame(3, substr_count($more, '<article'));

        foreach (['Här visas din första artikel', 'Tid · Författare'] as $standIn) {
            $this->assertStringNotContainsString($standIn, $html);
        }
        // Every story here is an RSS article, so "Mest lästa" (manual articles only) tells staff why it is empty.
        $this->assertStringContainsString('Manuella artiklar visas här när de publiceras.', $html);
        $this->assertStringNotContainsString('Unselected story', $html);
        $this->assertSame(1, substr_count($html, '<h1'));
        $this->assertSame(4, substr_count($html, 'data-live-name')); // + the publisher line in the footer

        $story1 = Article::where('title', 'Story 1')->firstOrFail();
        $this->assertStringContainsString('href="'.route('admin.superblogs.preview.article', [$superblog, $story1]).'"', $cover);
        $this->assertNothingIsMadeUp($html);
    }

    public function test_the_ticker_and_the_framed_ad_slot_are_on_page_one(): void
    {
        [$admin, $superblog] = $this->aventyrMagazine('published');
        $this->makeArticle($superblog, 'Ticker story', now()->subMinute());

        $html = $this->preview($admin, $superblog);

        $this->assertStringContainsString('Ticker story<', $this->part($html, '<section aria-labelledby="ticker-heading"'));
        $this->assertStringContainsString('<aside aria-label="Annons" class="flex justify-center border-y border-ink bg-pale p-3 md:p-5">', $html);
        $this->assertSame(1, substr_count($html, 'data-ad-slot'));
        $this->assertStringNotContainsString('data-ad-slot', $this->publicPage($superblog));
    }

    public function test_most_read_is_a_numbered_list_beside_the_picture_of_its_first_article(): void
    {
        [$admin, $superblog] = $this->aventyrMagazine('published');
        foreach (range(1, 6) as $number) {
            $this->makeArticle($superblog, "Manual {$number}", Carbon::parse('2026-12-09 14:00')->subMinutes($number));
        }
        $first = Article::where('title', 'Manual 1')->firstOrFail();
        $first->image()->create(['path' => 'articles/'.$first->getKey().'/cover.jpg', 'filename' => 'cover.jpg', 'mime_type' => 'image/jpeg', 'alt_text' => 'En stig genom skogen']);
        $this->snapshotPublishedArticle($first->fresh());

        $mostRead = $this->part($this->preview($admin, $superblog), '<section aria-labelledby="most-read-heading"');

        $this->assertStringContainsString('Mest lästa artiklar just nu', $mostRead);
        $list = $this->part($mostRead, '<ol');
        $this->assertTrue($this->inOrder($list, ['>01<', 'Manual 1<', '>02<', 'Manual 2<', '>05<', 'Manual 5<']));
        $this->assertSame(5, substr_count($list, '<li'));
        $this->assertStringNotContainsString('Manual 6', $mostRead);

        // The picture is a link to article 01, by the same rules as its title: inside the preview here.
        $picture = $this->picture($mostRead, route('admin.superblogs.preview.article', [$superblog, $first]));
        $this->assertStringContainsString('src="'.route('admin.superblogs.articles.image', [$superblog, $first]).'"', $picture);
        $this->assertStringContainsString('alt="En stig genom skogen"', $picture);

        // The public page links to the public article.
        $publicMostRead = $this->part($this->publicPage($superblog), '<section aria-labelledby="most-read-heading"');
        $this->picture($publicMostRead, ArticlePage::url($superblog, $first->fresh(), false));

        // Without a picture, the first article's chart stands in, with the same link and caption; no stripes on a
        // page with articles.
        $first->image()->delete();
        $this->snapshotPublishedArticle($first->fresh());
        $mostRead = $this->part($this->preview($admin, $superblog), '<section aria-labelledby="most-read-heading"');
        $picture = $this->picture($mostRead, route('admin.superblogs.preview.article', [$superblog, $first]));
        $this->assertStringNotContainsString('<img', $mostRead);
        $this->assertStringContainsString('<svg viewBox="0 0 160 100"', $picture);
        $this->assertStringNotContainsString('repeating-linear-gradient', $mostRead);
    }

    public function test_most_read_explains_itself_when_there_are_articles_but_no_manual_ones(): void
    {
        [$admin, $superblog] = $this->aventyrMagazine('published');
        $this->makeArticle($superblog, 'RSS story', now(), source: 'rss');

        $this->assertStringContainsString('Manuella artiklar visas här när de publiceras.', $this->preview($admin, $superblog));

        $mostRead = $this->part($this->publicPage($superblog), '<section aria-labelledby="most-read-heading"');
        $this->assertStringContainsString('De mest lästa artiklarna visas här snart.', $mostRead);
        // No article to take a picture from, so the list takes the whole width.
        $this->assertStringNotContainsString('grid-cols-2', $mostRead);
    }

    public function test_an_empty_magazine_shows_only_stand_ins_in_the_preview(): void
    {
        [$admin, $superblog] = $this->aventyrMagazine('draft');

        $html = $this->preview($admin, $superblog);

        $this->assertStringContainsString('Här visas din första artikel', $html);
        $this->assertStringContainsString('Omslagsbild', $html);
        // Three latest, two large and three more cards.
        $this->assertSame(8, substr_count($html, 'Tid · Författare'));
        $mostRead = $this->part($html, '<section aria-labelledby="most-read-heading"');
        $this->assertSame(5, substr_count($mostRead, 'h-5 w-[80%] rounded-[3px] bg-ink/14'));
        $this->assertStringContainsString('repeating-linear-gradient', $mostRead);
        // No article yet, so the picture stand-in links nowhere.
        $this->assertStringNotContainsString('<a ', $mostRead);
        $this->assertStringContainsString('Publicerade manuella artiklar rullar här.', $html);
        $this->assertSame(1, substr_count($html, 'data-ad-slot'));
        $this->assertSame(1, substr_count($html, '<h1'));
        $this->assertStringContainsString('data-admin-preview-superblog-id="'.$superblog->getKey().'"', $html);
        $this->assertNothingIsMadeUp($html);
    }

    public function test_the_live_page_leaves_out_every_stand_in_and_empty_slot(): void
    {
        [, $superblog] = $this->aventyrMagazine('published');

        $empty = $this->publicPage($superblog);
        foreach (['Omslagsartikel', 'latest-heading', 'large-heading', 'more-heading'] as $absent) {
            $this->assertStringNotContainsString($absent, $empty);
        }
        $this->assertStringContainsString('De mest lästa artiklarna visas här snart.', $empty);

        $this->makeArticle($superblog, 'Only story', now()->subMinute(), source: 'rss');
        $html = $this->publicPage($superblog);

        $this->assertStringContainsString('Only story</a>', $html);
        foreach (['latest-heading', 'large-heading', 'more-heading', 'Här visas din första artikel', 'Tid · Författare', 'Omslagsbild', 'data-ad-slot', 'ticker-heading', 'data-preview-edit-link', 'data-admin-preview-superblog-id', '<meta name="robots"', 'repeating-linear-gradient'] as $absent) {
            $this->assertStringNotContainsString($absent, $html);
        }
        $this->assertNothingIsMadeUp($html);
    }

    public function test_later_pages_show_only_cards_and_page_links(): void
    {
        [$admin, $superblog] = $this->aventyrMagazine('published');
        foreach (range(1, 11) as $number) {
            $this->makeArticle($superblog, "Story {$number}", Carbon::parse('2026-12-09 14:00')->subMinutes($number), source: 'rss');
        }

        $this->assertStringContainsString('aria-label="Sida 2"', $this->publicPage($superblog));

        $html = $this->get(route('public.superblogs.show', [$superblog, 'sida' => 2]))->assertOk()->getContent();
        $older = $this->part($html, '<section aria-labelledby="older-heading"');

        $this->assertTrue($this->inOrder($older, ['Story 10<', 'Story 11<']));
        $this->assertSame(2, substr_count($older, '<article'));
        $this->assertStringContainsString('– Sida 2</title>', $html);
        $this->assertStringContainsString('<nav aria-label="Sidor"', $html);
        $this->assertSame(1, substr_count($html, '<h1'));
        foreach (['ticker-heading', 'most-read-heading', 'Omslagsartikel', 'data-ad-slot'] as $absent) {
            $this->assertStringNotContainsString($absent, $html);
        }

        $preview = $this->actingAs($admin)->get(route('admin.superblogs.preview', [$superblog, 'sida' => 2]))->assertOk()->getContent();
        $this->assertStringNotContainsString('data-ad-slot', $preview);
        $this->assertStringNotContainsString('Tid · Författare', $preview);
    }

    public function test_every_page_holds_up_to_nine_articles_with_page_links_as_in_the_other_templates(): void
    {
        [, $superblog] = $this->aventyrMagazine('published');
        // RSS articles, so none of them also appears in "Mest lästa" or the ticker (manual articles only).
        foreach (range(1, 20) as $number) {
            $this->makeArticle($superblog, "Story {$number}", Carbon::parse('2026-12-09 14:00')->subMinutes($number), source: 'rss');
        }
        $pages = [1 => range(1, 9), 2 => range(10, 18), 3 => [19, 20]];

        foreach (['template-modern', 'template-classic', 'template-rutor', 'template-aventyr'] as $templateKey) {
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

        // Äventyr's later pages are one plain set of cards, without the front page's slots.
        $older = $this->part($this->get(route('public.superblogs.show', [$superblog, 'sida' => 2]))->getContent(), '<section aria-labelledby="older-heading"');
        $this->assertSame(9, substr_count($older, '<article'));
        $this->assertStringContainsString('grid grid-cols-3', $older);

        // Exactly nine articles fit on one page, so there are no page links.
        $superblog->articles()->whereIn('title', ['Story 10', 'Story 11', 'Story 12', 'Story 13', 'Story 14', 'Story 15', 'Story 16', 'Story 17', 'Story 18', 'Story 19', 'Story 20'])->delete();
        $this->assertStringNotContainsString('<nav aria-label="Sidor"', $this->publicPage($superblog));
    }

    public function test_a_long_magazine_name_can_break_in_the_heading_and_the_footer(): void
    {
        [, $superblog] = $this->aventyrMagazine('published');
        $superblog->update(['name' => str_repeat('Långtnamnutanmellanrum', 6)]);

        $html = $this->publicPage($superblog);

        $this->assertMatchesRegularExpression('/<h1 class="[^"]*wrap-anywhere[^"]*"><span data-live-name>/', $html);
        $this->assertMatchesRegularExpression('/<p class="[^"]*wrap-anywhere[^"]*"><span data-live-name>/', $html);
        $this->assertMatchesRegularExpression('/<small class="[^"]*wrap-anywhere[^"]*">/', $html);
    }

    public function test_the_live_page_and_the_preview_show_the_published_introduction_not_a_later_draft(): void
    {
        [$admin, $superblog] = $this->aventyrMagazine('published');
        $article = $this->makeArticle($superblog, 'Published story', now()->subMinute());
        $this->storeIntroduction($article, 'Den publicerade ingressen.');
        $this->snapshotPublishedArticle($article->fresh());
        $this->storeIntroduction($article->fresh(), 'Ett opublicerat utkast.');
        // The working version really holds the draft, so the page below has a draft it could wrongly show.
        $this->assertStringContainsString('opublicerat utkast', $article->fresh()->content);

        foreach ([$this->publicPage($superblog), $this->preview($admin, $superblog)] as $html) {
            $this->assertStringContainsString('Den publicerade ingressen.</p>', $this->part($html, '<section aria-label="Omslagsartikel"'));
            $this->assertStringNotContainsString('opublicerat utkast', $html);
        }
    }

    public function test_every_theme_draws_the_page(): void
    {
        [$admin, $superblog] = $this->aventyrMagazine('published');
        $this->makeArticle($superblog, 'Themed story', now()->subMinute());

        // Without a saved theme the template's own theme is used.
        $this->assertStringContainsString('data-theme="skog"', $this->publicPage($superblog));

        foreach (Theme::NAMES as $theme) {
            $superblog->update(['settings' => ['theme' => ['name' => $theme]]]);

            $this->assertStringContainsString('data-theme="'.$theme.'"', $this->publicPage($superblog));
            $this->assertStringContainsString('data-theme="'.$theme.'"', $this->preview($admin, $superblog));
        }
    }

    /** @return array{User, Superblog} */
    private function aventyrMagazine(string $status): array
    {
        $admin = $this->makeUser(approved: true, superAdmin: true);
        $superblog = $this->makeSuperblog($admin);
        $superblog->template->forceFill(['seed_key' => 'template-aventyr'])->save();
        $superblog->update(['status' => $status, 'domain' => 'aventyr.test']);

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
            ->assertViewIs('templates.aventyr.home')
            ->getContent();
    }

    private function publicPage(Superblog $superblog): string
    {
        return $this->get(route('public.superblogs.show', $superblog))
            ->assertOk()
            ->assertViewIs('templates.aventyr.home')
            ->getContent();
    }

    /** One part of the page, from its opening tag to the matching closing tag of the same name. */
    private function part(string $html, string $opening): string
    {
        $tag = substr(strtok($opening, ' '), 1);
        $this->assertSame(1, preg_match('#'.preg_quote($opening, '#').'.*?</'.$tag.'>#s', $html, $match), "Missing {$opening}");

        return $match[0];
    }

    /**
     * The picture beside "Mest lästa": one link to $href holding the picture and a caption with "01" (for the eye
     * only) and the first article's title on a solid paper-colored box.
     */
    private function picture(string $mostRead, string $href): string
    {
        $picture = $this->part($mostRead, '<a href="'.$href.'"');

        $this->assertStringContainsString('class="group/picture', $picture);
        $this->assertStringContainsString('bg-paper px-4 py-3 text-ink', $picture);
        $this->assertStringContainsString('<span aria-hidden="true" class="text-[11px] font-bold text-primary">01</span>', $picture);
        $this->assertStringContainsString('>Manual 1</span>', $picture);
        // The title's own link in the list goes to the same article, so there are exactly two.
        $this->assertSame(2, substr_count($mostRead, 'href="'.$href.'"'));

        return $picture;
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
        // No menu, search, sections, reading times, photo credits, quotes, newsletter, social links or reader
        // accounts exist, so none of them may appear.
        foreach (['data-account-link', 'Logga in', 'Prenumerera', 'Meny', 'Sök', 'min läsning', 'Foto', 'Instagram', 'YouTube', 'Fältanteckning', 'Brev från'] as $absent) {
            $this->assertStringNotContainsString($absent, $html);
        }
    }
}
