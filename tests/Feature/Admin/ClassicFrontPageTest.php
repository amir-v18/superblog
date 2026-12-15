<?php

namespace Tests\Feature\Admin;

use App\Models\Article;
use App\Models\Superblog;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Tests\Concerns\CreatesPublishedArticleSnapshots;
use Tests\Concerns\CreatesSuperblogs;
use Tests\TestCase;

/**
 * The Klassisk tidning front page in the builder's preview: real articles fill the slots in reading order,
 * and every slot without one keeps its stand-in, so nothing is ever made up.
 */
class ClassicFrontPageTest extends TestCase
{
    use CreatesPublishedArticleSnapshots, CreatesSuperblogs, RefreshDatabase;

    /** Sample texts from the design that must never reach a real page. */
    // "Prenumerera" is left out: the header has a real (for now inactive) button with that name (x-site-account-links).
    private const DESIGN_SAMPLES = ['5 kronor', 'Vädret', 'Pris', 'Årg.', 'Grundad', 'Annons', 'Små annonser', 'Allmän Tidning', 'Budbäraren', 'Fortsättning', 'vår medarbetare'];

    public function test_articles_fill_the_lead_the_news_and_the_row_in_order(): void
    {
        $this->travelTo(Carbon::parse('2026-11-19 15:00:00'));
        [$admin, $superblog] = $this->classicMagazine('published');
        // Story 1 is the newest. Each one is a minute older than the one before.
        foreach (range(1, 7) as $number) {
            $this->makeArticle($superblog, "Story {$number}", Carbon::parse('2026-11-09 14:00')->subMinutes($number));
        }
        $this->makeArticle($superblog, 'Unselected story', now(), selected: false);

        $html = $this->preview($admin, $superblog);
        $lead = $this->part($html, '<section aria-label="Huvudartikel"');
        $news = $this->part($html, '<section aria-labelledby="news-heading"');
        $row = $this->part($html, '<section aria-labelledby="more-heading"');

        $this->assertStringContainsString('Story 1<', $lead);
        $this->assertTrue($this->inOrder($news, ['Story 2<', 'Story 3<']));
        $this->assertTrue($this->inOrder($row, ['Story 4<', 'Story 5<', 'Story 6<', 'Story 7<']));
        // Exactly seven articles fill the first row, so no extra row follows.
        $this->assertSame(1, substr_count($row, 'grid grid-cols-4'));
        $this->assertSame(4, substr_count($row, '<article'));
        $leadArticle = Article::where('title', 'Story 1')->firstOrFail();
        $leadCreatedDate = $leadArticle->created_at->locale('sv')->isoFormat('D MMM YYYY');
        $this->assertStringContainsString('<span>Skapad:</span>', $lead);
        $this->assertStringContainsString('>'.$leadCreatedDate.'</time>', $lead);

        // Every slot is taken, so no stand-ins are left, and the "Mest lästa" list is full as well.
        foreach (['Här visas din första artikel', 'Av redaktionen', 'rounded-[3px] bg-ink/14', 'Manuella artiklar visas här'] as $standIn) {
            $this->assertStringNotContainsString($standIn, $html);
        }
        $this->assertStringNotContainsString('Unselected story', $html);
        $this->assertNothingIsMadeUp($html);

        // The magazine name stays the single H1; the lead story is an H2 and the others H3.
        $this->assertSame(1, substr_count($html, '<h1'));
        $this->assertSame(1, substr_count($lead, '<h2'));
        $this->assertSame(3, substr_count($html, 'data-live-name')); // + the publisher line in the footer

        // Links go to the public article page, in a new tab, as on the Modern front page.
        $story1 = Article::where('title', 'Story 1')->firstOrFail();
        $this->assertStringContainsString('href="'.route('admin.superblogs.preview.article', [$superblog, $story1]).'"', $lead);
    }

    public function test_classic_homepage_uses_an_articles_attached_image_in_its_existing_image_slot(): void
    {
        [$admin, $superblog] = $this->classicMagazine('draft');
        $article = $this->makeArticle($superblog, 'Story with image', null, status: 'draft');
        $article->image()->create([
            'path' => "articles/{$article->getKey()}/cover.jpg",
            'filename' => 'cover.jpg',
            'mime_type' => 'image/jpeg',
            'alt_text' => 'A quiet lakeside',
        ]);
        $adminImageUrl = route('admin.superblogs.articles.image', [$superblog, $article]);

        $html = $this->preview($admin, $superblog);
        $lead = $this->part($html, '<section aria-label="Huvudartikel"');

        $this->assertStringContainsString('src="'.$adminImageUrl.'"', $lead);
        $this->assertStringContainsString('alt="A quiet lakeside"', $lead);
        $this->assertStringNotContainsString('Huvudbild</span>', $lead);
    }

    public function test_articles_after_the_seventh_get_more_rows_of_four_and_later_pages_hold_the_rest(): void
    {
        [$admin, $superblog] = $this->classicMagazine('published');
        foreach (range(1, 18) as $number) {
            $this->makeArticle($superblog, "Story {$number}", now()->subMinutes($number));
        }

        // Page 1 holds nine articles: the lead, two news items, a row of four (4–7) and a row with 8–9 without stand-ins.
        $firstPage = $this->preview($admin, $superblog);
        $row = $this->part($firstPage, '<section aria-labelledby="more-heading"');
        $this->assertTrue($this->inOrder($row, array_map(fn ($number) => "Story {$number}<", range(4, 9))));
        $this->assertSame(2, substr_count($row, 'grid grid-cols-4'));
        $this->assertSame(6, substr_count($row, '<article'));
        $this->assertStringNotContainsString('rounded-[3px] bg-ink/14', $row);
        // Story 10 is not in the rows; as a manual article it may still run in the "Aktuellt just nu" ticker.
        $this->assertStringNotContainsString('Story 10<', $row);
        $this->assertStringContainsString('href="'.route('admin.superblogs.preview', [$superblog, 'sida' => 2]).'"', $firstPage);

        // Page 2 has no lead or side columns: its nine articles (10–18) fill rows of four.
        $secondPage = $this->actingAs($admin)
            ->get(route('admin.superblogs.preview', [$superblog, 'sida' => 2]))
            ->assertOk()
            ->assertSee('<title>Dagens Budbärare – Sida 2</title>', false)
            ->getContent();
        $this->assertStringNotContainsString('<section aria-label="Huvudartikel"', $secondPage);
        $row = $this->part($secondPage, '<section aria-labelledby="more-heading"');
        $this->assertStringContainsString('Äldre artiklar · Sida 2', $row);
        $this->assertTrue($this->inOrder($row, array_map(fn ($number) => "Story {$number}<", range(10, 18))));
        $this->assertSame(3, substr_count($row, 'grid grid-cols-4'));
        $this->assertSame(9, substr_count($row, '<article'));

        $this->get(route('admin.superblogs.preview', [$superblog, 'sida' => 3]))->assertNotFound();
    }

    public function test_most_read_lists_the_newest_published_manual_articles_numbered(): void
    {
        $this->travelTo(Carbon::parse('2026-11-19 15:00:00'));
        [$admin, $superblog] = $this->classicMagazine('published');
        // The same articles as the Modern front page: manual, published, selected and dated, at most five, newest first.
        foreach (range(1, 6) as $number) {
            $this->makeArticle($superblog, "Manual {$number}", now()->subMinutes($number));
        }
        $this->makeArticle($superblog, 'From a feed', now(), source: 'rss');
        $this->makeArticle($superblog, 'Not selected', now(), selected: false);

        $mostRead = $this->part($this->preview($admin, $superblog), '<section aria-labelledby="most-read-heading"');

        $this->assertStringContainsString('>Mest lästa</h2>', $mostRead);
        $this->assertTrue($this->inOrder($mostRead, ['>1<', 'Manual 1<', '>2<', 'Manual 2<', '>3<', 'Manual 3<', '>4<', 'Manual 4<', '>5<', 'Manual 5<']));
        $this->assertSame(5, substr_count($mostRead, '<li'));
        $this->assertSame(5, substr_count($mostRead, '<time datetime='));
        $this->assertStringContainsString('>19 nov 2026</time>', $mostRead);
        foreach (['Manual 6', 'From a feed', 'Not selected', 'rounded-[3px] bg-ink/14'] as $missing) {
            $this->assertStringNotContainsString($missing, $mostRead);
        }
        // The list is numbered for screen readers already, so the printed numbers are skipped by them.
        $this->assertSame(5, substr_count($mostRead, '<span aria-hidden="true"'));

        $manual1 = Article::where('title', 'Manual 1')->firstOrFail();
        $manual1CreatedDate = $manual1->created_at->locale('sv')->isoFormat('D MMM YYYY');
        $this->assertStringContainsString('<span>Skapad:</span>', $mostRead);
        $this->assertStringContainsString('>'.$manual1CreatedDate.'</time>', $mostRead);
        $this->assertStringContainsString('href="'.route('admin.superblogs.preview.article', [$superblog, $manual1]).'"', $mostRead);
    }

    public function test_most_read_explains_itself_when_there_are_articles_but_no_manual_ones(): void
    {
        [$admin, $superblog] = $this->classicMagazine('published');
        $this->makeArticle($superblog, 'From a feed', now(), source: 'rss');

        $mostRead = $this->part($this->preview($admin, $superblog), '<section aria-labelledby="most-read-heading"');

        // The same text as the Modern front page, and no stand-ins, since the magazine does have articles.
        $this->assertStringContainsString('Manuella artiklar visas här när de publiceras.', $mostRead);
        $this->assertStringNotContainsString('<ol', $mostRead);
        $this->assertStringNotContainsString('From a feed', $mostRead);
    }

    public function test_slots_without_an_article_keep_their_stand_ins(): void
    {
        [$admin, $superblog] = $this->classicMagazine('published');
        foreach (range(1, 3) as $number) {
            $this->makeArticle($superblog, "Story {$number}", now()->subMinutes($number));
        }

        $html = $this->preview($admin, $superblog);
        $mostRead = $this->part($html, '<section aria-labelledby="most-read-heading"');
        $row = $this->part($html, '<section aria-labelledby="more-heading"');

        // The lead and both news items are filled.
        $this->assertStringContainsString('Story 1<', $this->part($html, '<section aria-label="Huvudartikel"'));
        $this->assertStringNotContainsString('Här visas din första artikel', $html);
        $this->assertStringNotContainsString('Av redaktionen', $html);

        // The row is still empty: four stand-ins without headlines.
        $this->assertStringNotContainsString('<h3', $row);
        $this->assertSame(4, substr_count($row, '<article'));
        // "Mest lästa" shows the three it has, without stand-ins for the rest, as on the Modern front page.
        $this->assertSame(3, substr_count($mostRead, '<li'));
        $this->assertStringNotContainsString('rounded-[3px] bg-ink/14', $mostRead);
        $this->assertNothingIsMadeUp($html);
    }

    public function test_the_live_page_leaves_out_every_stand_in_and_empty_column(): void
    {
        [, $superblog] = $this->classicMagazine('published');
        $superblog->forceFill(['domain' => 'klassisk-live.test'])->save();
        // Two RSS articles: the lead and one news item. No manual articles, so "Mest lästa" only has its note.
        foreach (range(1, 2) as $number) {
            $this->makeArticle($superblog, "Story {$number}", now()->subMinutes($number), source: 'rss');
        }

        $html = $this->get(route('public.superblogs.show', $superblog))->assertOk()->getContent();
        $news = $this->part($html, '<section aria-labelledby="news-heading"');

        $this->assertStringContainsString('Story 1<', $this->part($html, '<section aria-label="Huvudartikel"'));
        $this->assertSame(1, substr_count($news, '<article'));
        $this->assertStringContainsString('grid grid-cols-[1fr_2.3fr_1fr] @max-[1000px]:grid-cols-2', $html);
        $this->assertStringContainsString('De mest lästa artiklarna visas här snart.', $this->part($html, '<section aria-labelledby="most-read-heading"'));
        // The lead has no picture, so it gets the themed chart instead of the striped slot (news items show none).
        $this->assertSame(1, substr_count($html, 'viewBox="0 0 160 100"'));
        $this->assertStringNotContainsString('more-heading', $html);
        foreach (['Här visas din första artikel', 'Av redaktionen', 'rounded-[3px] bg-ink/14', 'Manuella artiklar visas här', 'Bild</span>'] as $standIn) {
            $this->assertStringNotContainsString($standIn, $html);
        }
    }

    public function test_an_empty_magazine_shows_only_stand_ins(): void
    {
        [$admin, $superblog] = $this->classicMagazine('draft');

        $html = $this->preview($admin, $superblog);
        $mostRead = $this->part($html, '<section aria-labelledby="most-read-heading"');

        $this->assertStringContainsString('Här visas din första artikel', $html);
        $this->assertSame(2, substr_count($html, 'Av redaktionen'));
        $this->assertStringNotContainsString('<h3', $html);
        $this->assertStringNotContainsString('/articles/', $html);
        // Five numbered stand-ins in "Mest lästa", as on the Modern front page.
        $this->assertSame(5, substr_count($mostRead, '<li'));
        $this->assertTrue($this->inOrder($mostRead, ['>1<', '>2<', '>3<', '>4<', '>5<']));
        $this->assertStringNotContainsString('<a ', $mostRead);
        $this->assertStringNotContainsString('Manuella artiklar visas här', $mostRead);
        $this->assertNothingIsMadeUp($html);
        // Without articles the magazine name is still the single H1, and it sits in both the H1 and the
        // footer, where both follow the builder's name field.
        $this->assertSame(1, substr_count($html, '<h1'));
        $this->assertSame(3, substr_count($html, 'data-live-name')); // + the publisher line in the footer
    }

    public function test_selected_drafts_show_their_created_date_in_the_offline_preview(): void
    {
        $this->travelTo(Carbon::parse('2026-11-19 15:00:00'));
        [$admin, $superblog] = $this->classicMagazine('draft');
        // Drafts have no publication timestamp, but still have a real creation date.
        foreach (range(1, 4) as $number) {
            $this->makeArticle($superblog, "Draft {$number}", null, status: 'draft');
        }

        $html = $this->preview($admin, $superblog);
        $row = $this->part($html, '<section aria-labelledby="more-heading"');

        $this->assertStringContainsString('Draft 4<', $this->part($html, '<section aria-label="Huvudartikel"'));
        $this->assertStringContainsString('Draft 1<', $row);
        $main = $this->part($html, '<main');
        $this->assertSame(1, substr_count($row, '<span>Skapad:</span>'));
        $this->assertSame(4, substr_count($main, '<span>Skapad:</span>'));
        $this->assertSame(4, substr_count($main, '<time datetime="'));
        $this->assertStringContainsString('>19 nov 2026</time>', $row);
        // Drafts are not published, so "Mest lästa" has none of them, as on the Modern front page.
        $this->assertStringContainsString('Manuella artiklar visas här när de publiceras.', $this->part($html, '<section aria-labelledby="most-read-heading"'));
    }

    /** @return array{0: User, 1: Superblog} */
    private function classicMagazine(string $status): array
    {
        $admin = $this->makeUser(approved: true, superAdmin: true);
        $superblog = $this->makeSuperblog($admin);
        $superblog->template->forceFill(['seed_key' => 'template-classic'])->save();
        $superblog->update(['status' => $status]);

        return [$admin, $superblog];
    }

    private function makeArticle(Superblog $superblog, string $title, ?Carbon $publishedAt, string $status = 'published', bool $selected = true, string $source = 'manual'): Article
    {
        $article = $superblog->articles()->create([
            'title' => $title,
            'slug' => str($title)->slug(),
            'content' => "<p>{$title} content.</p>",
            'source_type' => $source,
            'status' => $status,
            'is_selected_for_publication' => $selected,
            'published_at' => $publishedAt,
            'created_at' => $publishedAt ?? now(),
        ]);

        return $this->snapshotPublishedArticle($article);
    }

    private function preview(User $admin, Superblog $superblog): string
    {
        return $this->actingAs($admin)->get(route('admin.superblogs.preview', $superblog))
            ->assertOk()
            ->assertViewIs('templates.classic.home')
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
        // The ad slot is a labelled placeholder (x-ad-slot), not a made-up ad from the design, so it is left out here.
        $html = preg_replace('/<aside aria-label="Annons".*?<\/aside>/s', '', $html);
        foreach (self::DESIGN_SAMPLES as $sample) {
            $this->assertStringNotContainsString($sample, $html);
        }
    }
}
