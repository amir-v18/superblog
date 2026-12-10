<?php

namespace Tests\Feature;

use App\Models\Article;
use App\Models\Superblog;
use App\Models\Template;
use App\Models\User;
use DateTimeInterface;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Blade;
use Illuminate\Support\Str;
use Tests\Concerns\CreatesPublishedArticleSnapshots;
use Tests\TestCase;

class PublicSuperblogTest extends TestCase
{
    use CreatesPublishedArticleSnapshots, RefreshDatabase;

    public function test_published_superblog_homepage_renders_public_articles_and_sidebar(): void
    {
        $superblog = $this->makeSuperblog('published', 'public-home');
        $olderManual = $this->makeArticle($superblog, 'Older manual article', 'manual', 'published', true, now()->subDays(2));
        $newerRss = $this->makeArticle($superblog, 'Newer RSS article', 'rss', 'published', true, now()->subDay());
        $newestManual = $this->makeArticle($superblog, 'Newest manual article', 'manual', 'published', true, now());
        $this->makeArticle($superblog, 'Draft article must not appear', 'manual', 'draft', true, now()->addDay());
        $this->makeArticle($superblog, 'Unselected article must not appear', 'manual', 'published', false, now()->addDay());
        $this->makeArticle($superblog, 'Undated article must not appear', 'manual', 'published', true, null);

        $response = $this->get(route('public.superblogs.show', $superblog))
            ->assertOk()
            ->assertSee($newestManual->title)
            ->assertSee($newerRss->title)
            ->assertSee($olderManual->title)
            ->assertSee(route('public.superblogs.articles.show', [$superblog, $newestManual]), false)
            ->assertDontSee('Draft article must not appear')
            ->assertDontSee('Unselected article must not appear')
            ->assertDontSee('Undated article must not appear');

        $html = $response->getContent();
        preg_match('/<section aria-label="Förstasidan".*?<\/section>/s', $html, $timelineMatch);
        $this->assertNotEmpty($timelineMatch);
        $rssPosition = strpos($timelineMatch[0], $newerRss->title);
        $olderPosition = strpos($timelineMatch[0], $olderManual->title);
        $this->assertNotFalse($rssPosition);
        $this->assertLessThan($olderPosition, $rssPosition);

        preg_match('/<aside aria-labelledby="latest-sidebar-heading".*?<\/aside>/s', $html, $match);
        $this->assertNotEmpty($match);
        $sidebar = $match[0];
        $newestSidebarPosition = strpos($sidebar, $newestManual->title);
        $olderSidebarPosition = strpos($sidebar, $olderManual->title);
        $this->assertNotFalse($newestSidebarPosition);
        $this->assertLessThan($olderSidebarPosition, $newestSidebarPosition);
        $this->assertStringNotContainsString($newerRss->title, $sidebar);
    }

    public function test_homepage_shows_manual_and_rss_bylines_above_article_dates_in_every_template(): void
    {
        $superblog = $this->makeSuperblog('published', 'homepage-bylines');
        $manual = $this->makeArticle($superblog, 'Manual byline story', 'manual', 'published', true, now());
        $createdAt = now()->subDays(2);
        $manual->forceFill([
            'author_name' => 'Editor Example',
            'created_at' => $createdAt,
            'content_modified_at' => $createdAt->copy()->addDay(),
        ])->save();
        $manual = $this->snapshotPublishedArticle($manual);
        $legacyManual = $this->makeArticle($superblog, 'Legacy manual story', 'manual', 'published', true, now()->subMinute());

        $source = $superblog->rssSources()->create([
            'name' => 'Byline feed',
            'url' => 'https://feeds.example.test/bylines.xml',
            'is_active' => true,
        ]);
        $item = $source->rssItems()->create([
            'title' => 'RSS source title',
            'url' => 'https://news.example.test/byline-story',
            'author' => 'Feed Writer',
            'content' => 'Original feed content.',
        ]);
        $rss = $this->makeArticle($superblog, 'RSS byline story', 'rss', 'published', true, now()->subSeconds(30));
        $rss->update([
            'rss_item_id' => $item->getKey(),
            'author_name' => 'AI Editor Example',
            'ai_status' => 'ready',
        ]);
        $rss = $this->snapshotPublishedArticle($rss);

        foreach (['template-modern', 'template-classic', 'template-rutor', 'template-aventyr', 'template-inredning'] as $templateKey) {
            $superblog->template->forceFill(['seed_key' => $templateKey])->save();
            $html = $this->get(route('public.superblogs.show', $superblog))
                ->assertOk()
                ->assertSee('Editor Example')
                ->assertSee('AI Editor Example')
                ->assertDontSee('Feed Writer')
                ->assertSee('Redaktionen')
                ->assertSee('Skapad:')
                ->assertSee('Senast ändrad:')
                ->getContent();

            $this->assertSame(1, preg_match(
                '/<div><span>Av <\/span><span class="font-semibold">Editor Example<\/span><\/div>\s*<div>\s*<span>Skapad:<\/span>.*?<\/div>\s*<div>\s*<span>Senast ändrad:<\/span>/s',
                $html,
            ));
            $this->assertStringContainsString($manual->title, $html);
            $this->assertStringContainsString($legacyManual->title, $html);
            $this->assertStringContainsString($rss->title, $html);
        }
    }

    public function test_homepage_and_article_page_use_the_same_attached_article_image(): void
    {
        $superblog = $this->makeSuperblog('published', 'article-image-home');
        $article = $this->makeArticle($superblog, 'Article with a picture', 'manual', 'published', true, now());
        $article->image()->create([
            'path' => "articles/{$article->getKey()}/cover.jpg",
            'filename' => 'cover.jpg',
            'mime_type' => 'image/jpeg',
            'alt_text' => 'A bright summer field',
        ]);
        $article = $this->snapshotPublishedArticle($article);
        $imageUrl = route('public.superblogs.articles.image', [$superblog, $article]);

        $this->get(route('public.superblogs.show', $superblog))
            ->assertOk()
            ->assertSee('src="'.$imageUrl.'"', false)
            ->assertSee('alt="A bright summer field"', false);

        $this->get(route('public.superblogs.articles.show', [$superblog, $article]))
            ->assertOk()
            ->assertSee('src="'.$imageUrl.'"', false)
            ->assertSee('alt="A bright summer field"', false);
    }

    public function test_published_homepage_pages_selected_manual_and_rss_articles_nine_at_a_time(): void
    {
        $superblog = $this->makeSuperblog('published', 'all-home-articles');
        $articles = collect();

        foreach (range(1, 12) as $number) {
            $articles->push($this->makeArticle(
                $superblog,
                "Timeline article {$number}",
                $number % 2 === 0 ? 'manual' : 'rss',
                'published',
                true,
                now()->subMinutes($number),
            ));
        }

        $this->makeArticle($superblog, 'Excluded unchecked story', 'rss', 'published', false, now()->addDay());
        $this->makeArticle($superblog, 'Excluded draft story', 'manual', 'draft', true, now()->addDay());
        $this->makeArticle($superblog, 'Excluded undated story', 'rss', 'published', true, null);

        // Page 1: the front page with the nine newest articles and links to page 2.
        $html = $this->get(route('public.superblogs.show', $superblog))
            ->assertOk()
            ->getContent();

        foreach (range(1, 9) as $number) {
            $this->assertStringContainsString(">Timeline article {$number}<", $html);
        }
        // Articles 10 and 12 are manual, so they may still appear in "Mest lästa" or the "Aktuellt just nu" ticker;
        // RSS article 11 belongs to page 2 only.
        $this->assertStringNotContainsString('>Timeline article 11<', $html);
        $this->assertStringContainsString('<nav aria-label="Sidor"', $html);
        $this->assertStringContainsString('href="'.route('public.superblogs.show', [$superblog, 'sida' => 2]).'" rel="next"', $html);
        $this->assertStringContainsString('<span aria-current="page"', $html);

        preg_match('/<aside aria-labelledby="latest-sidebar-heading".*?<\/aside>/s', $html, $sidebarMatch);
        $this->assertNotEmpty($sidebarMatch);
        $this->assertStringContainsString('Timeline article 10', $sidebarMatch[0]);
        $this->assertStringNotContainsString('Timeline article 9', $sidebarMatch[0]);
        $this->assertLessThan(strpos($sidebarMatch[0], 'Timeline article 10'), strpos($sidebarMatch[0], 'Timeline article 8'));

        // Page 2: only a grid of the older articles, newest first, with no front-page slots or sidebar.
        $secondPage = $this->get(route('public.superblogs.show', [$superblog, 'sida' => 2]))
            ->assertOk()
            ->assertSee('<title>'.$superblog->name.' – Sida 2</title>', false)
            ->getContent();

        preg_match('/<section aria-labelledby="older-heading".*?<\/section>/s', $secondPage, $match);
        $this->assertNotEmpty($match);
        $this->assertSame(3, substr_count($match[0], '<article'));
        $this->assertLessThan(strpos($match[0], 'Timeline article 11'), strpos($match[0], 'Timeline article 10'));
        $this->assertLessThan(strpos($match[0], 'Timeline article 12'), strpos($match[0], 'Timeline article 11'));
        $this->assertStringNotContainsString('latest-sidebar-heading', $secondPage);
        $this->assertStringNotContainsString('>Timeline article 9<', $secondPage);
        $this->assertStringContainsString('href="'.route('public.superblogs.show', [$superblog, 'sida' => 1]).'" rel="prev"', $secondPage);

        foreach ([$html, $secondPage] as $page) {
            foreach (['Excluded unchecked story', 'Excluded draft story', 'Excluded undated story'] as $title) {
                $this->assertStringNotContainsString($title, $page);
            }
        }

        $this->get(route('public.superblogs.show', [$superblog, 'sida' => 3]))->assertNotFound();
        // An invalid page number falls back to page 1.
        $this->get(route('public.superblogs.show', [$superblog, 'sida' => 'abc']))->assertOk()->assertSee('>Timeline article 1<', false);
    }

    public function test_the_aktuellt_just_nu_ticker_repeats_mest_lasta_until_it_overflows_in_every_template(): void
    {
        $superblog = $this->makeSuperblog('published', 'ticker-home');
        $this->makeArticle($superblog, 'RSS story stays out of the ticker', 'rss', 'published', true, now()->addMinute());
        foreach (range(1, 5) as $number) {
            $this->makeArticle($superblog, "Most read {$number}", 'manual', 'published', true, now()->subMinutes($number));
        }

        // While all five fit in "Mest lästa", the ticker runs the same five.
        $html = $this->get(route('public.superblogs.show', $superblog))->assertOk()->getContent();
        preg_match('/<section aria-labelledby="ticker-heading".*?<\/section>/s', $html, $match);
        $this->assertNotEmpty($match);
        foreach (range(1, 5) as $number) {
            $this->assertStringContainsString("Most read {$number}<", $match[0]);
        }
        $this->assertStringNotContainsString('RSS story stays out of the ticker', $match[0]);

        $this->makeArticle($superblog, 'Ticker story six', 'manual', 'published', true, now()->subMinutes(6));
        $this->makeArticle($superblog, 'Ticker story seven', 'manual', 'published', true, now()->subMinutes(7));

        foreach (['template-modern', 'template-classic', 'template-rutor', 'template-aventyr', 'template-inredning'] as $templateKey) {
            $superblog->template->forceFill(['seed_key' => $templateKey])->save();
            $html = $this->get(route('public.superblogs.show', $superblog))->assertOk()->getContent();

            preg_match('/<section aria-labelledby="ticker-heading".*?<\/section>/s', $html, $match);
            $this->assertNotEmpty($match, $templateKey);
            $ticker = $match[0];
            $this->assertStringContainsString('Aktuellt just nu', $ticker);
            $this->assertStringContainsString('Ticker story six', $ticker);
            $this->assertStringContainsString('Ticker story seven', $ticker);
            $this->assertStringNotContainsString('Most read 5', $ticker);
            $this->assertStringNotContainsString('RSS story stays out of the ticker', $ticker);
            // The second copy only closes the loop: hidden from screen readers and skipped by the keyboard.
            $this->assertSame(1, substr_count($ticker, 'aria-hidden="true" class="news-ticker-copy'));
            $this->assertSame(2, substr_count($ticker, 'tabindex="-1"'));
        }
    }

    public function test_the_front_page_ad_slot_is_a_placeholder_only_in_the_admin_preview_in_every_template(): void
    {
        $admin = User::factory()->create(['approval_status' => 'approved', 'is_super_admin' => true]);
        $superblog = $this->makeSuperblog('published', 'ad-slot', $admin);
        foreach (range(1, 10) as $number) {
            $this->makeArticle($superblog, "Ad slot story {$number}", 'rss', 'published', true, now()->subMinutes($number));
        }

        foreach (['template-modern', 'template-classic', 'template-rutor', 'template-aventyr', 'template-inredning'] as $templateKey) {
            $superblog->template->forceFill(['seed_key' => $templateKey])->save();

            $preview = $this->actingAs($admin)->get(route('admin.superblogs.preview', $superblog))->assertOk();
            $preview->assertSee('<aside aria-label="Annons"', false)->assertSee('Annonsplats');
            $this->assertSame(1, substr_count($preview->getContent(), 'data-ad-slot'), $templateKey);

            // No ads exist yet, so the live page and later preview pages have no slot.
            $this->get(route('public.superblogs.show', $superblog))->assertOk()->assertDontSee('data-ad-slot', false);
            $this->actingAs($admin)->get(route('admin.superblogs.preview', [$superblog, 'sida' => 2]))
                ->assertOk()->assertDontSee('data-ad-slot', false);
        }
    }

    public function test_the_band_ticker_runs_its_titles_in_a_strip_of_the_primary_color(): void
    {
        $superblog = $this->makeSuperblog('published', 'band-ticker');
        $article = $this->makeArticle($superblog, 'Band story', 'manual', 'published', true, now());

        $ticker = Blade::render(
            '<x-news-ticker :articles="$articles" :superblog="$superblog" variant="band" />',
            ['articles' => collect([$article]), 'superblog' => $superblog],
        );

        $this->assertStringContainsString('bg-primary text-paper', $ticker);
        $this->assertStringContainsString('Aktuellt just nu', $ticker);
        $this->assertSame(2, substr_count($ticker, 'Band story<'));
        $this->assertSame(1, substr_count($ticker, 'aria-hidden="true" class="news-ticker-copy'));
        $this->assertStringContainsString('focus-visible:outline-paper', $ticker);

        // Empty: left out on the live page, explained in the preview.
        $empty = ['articles' => collect(), 'superblog' => $superblog];
        $this->assertSame('', trim(Blade::render('<x-news-ticker :articles="$articles" :superblog="$superblog" variant="band" />', $empty)));
        $this->assertStringContainsString(
            'Publicerade manuella artiklar rullar här.',
            Blade::render('<x-news-ticker :articles="$articles" :superblog="$superblog" :is-preview="true" variant="band" />', $empty),
        );
    }

    public function test_the_framed_ad_slot_is_a_placeholder_only_in_the_admin_preview(): void
    {
        $preview = Blade::render('<x-ad-slot :is-preview="true" variant="framed" />');

        $this->assertStringContainsString('<aside aria-label="Annons" class="flex justify-center border-y border-ink bg-pale p-3 md:p-5">', $preview);
        $this->assertSame(1, substr_count($preview, 'data-ad-slot'));
        $this->assertStringContainsString('Annonsplats', $preview);

        $this->assertSame('', trim(Blade::render('<x-ad-slot :is-preview="false" variant="framed" />')));
    }

    public function test_modern_and_classic_headers_have_inactive_logga_in_and_prenumerera_buttons_and_the_new_templates_have_none(): void
    {
        $superblog = $this->makeSuperblog('published', 'account-links');
        $article = $this->makeArticle($superblog, 'Header story', 'manual', 'published', true, now());

        // Rutor, Äventyr and Inredning have no reader buttons at all (decided December 2026), so nothing hints at
        // accounts that do not exist.
        foreach (['template-rutor', 'template-aventyr', 'template-inredning'] as $templateKey) {
            $superblog->template->forceFill(['seed_key' => $templateKey])->save();
            foreach ([
                route('public.superblogs.show', $superblog),
                route('public.superblogs.articles.show', [$superblog, $article->published_slug]),
            ] as $url) {
                $html = $this->get($url)->assertOk()->getContent();
                $this->assertStringNotContainsString('data-account-link', $html, "{$templateKey} {$url}");
                $this->assertStringNotContainsString('Prenumerera', $html, "{$templateKey} {$url}");
            }
        }

        foreach (['template-modern', 'template-classic'] as $templateKey) {
            $superblog->template->forceFill(['seed_key' => $templateKey])->save();

            foreach ([
                route('public.superblogs.show', $superblog),
                route('public.superblogs.articles.show', [$superblog, $article->published_slug]),
            ] as $url) {
                $header = Str::between($this->get($url)->assertOk()->getContent(), '<header', '</header>');
                // Only for the look until readers have accounts: buttons that do nothing, not links to missing pages.
                $this->assertMatchesRegularExpression('#<button type="button" aria-disabled="true" title="Kommer snart" data-account-link="login"[^>]*>Logga in</button>#', $header, "{$templateKey} {$url}");
                $this->assertMatchesRegularExpression('#<button type="button" aria-disabled="true" title="Kommer snart" data-account-link="subscribe"[^>]*>Prenumerera</button>#', $header, "{$templateKey} {$url}");
            }
        }
    }

    public function test_unpublished_superblog_homepage_returns_not_found(): void
    {
        $superblog = $this->makeSuperblog('draft', 'offline-home');

        $this->get(route('public.superblogs.show', $superblog))
            ->assertNotFound();
    }

    public function test_the_live_homepage_shows_only_real_articles_while_the_preview_keeps_the_empty_slots(): void
    {
        $admin = User::factory()->create(['approval_status' => 'approved', 'is_super_admin' => true]);
        $empty = $this->makeSuperblog('published', 'empty-layout', $admin);
        $oneArticle = $this->makeSuperblog('published', 'one-article-layout');
        $this->makeArticle($oneArticle, 'Single homepage story', 'rss', 'published', true, now());

        $severalArticles = $this->makeSuperblog('published', 'several-articles-layout');
        foreach (range(1, 4) as $number) {
            $this->makeArticle($severalArticles, "Homepage story {$number}", 'rss', 'published', true, now()->subMinutes($number));
        }

        $emptyHtml = $this->get(route('public.superblogs.show', $empty))->assertOk()->getContent();
        $oneArticleHtml = $this->get(route('public.superblogs.show', $oneArticle))->assertOk()->getContent();
        $severalArticlesHtml = $this->get(route('public.superblogs.show', $severalArticles))->assertOk()->getContent();

        // Live: no striped stand-ins, and the top row only has the columns that have something in them. "Mest lästa"
        // always stays, with a one-line note while it is empty.
        $this->assertSame(0, substr_count($emptyHtml, '<article'));
        $this->assertStringContainsString('grid grid-cols-1 gap-6', $emptyHtml);
        $this->assertStringNotContainsString('Nytt från redaktionen', $emptyHtml);

        $this->assertSame(1, substr_count($oneArticleHtml, '<article'));
        $this->assertStringContainsString('grid grid-cols-[2fr_.9fr] gap-6', $oneArticleHtml);
        $this->assertStringContainsString('Single homepage story', $oneArticleHtml);
        $this->assertStringNotContainsString('Här visas din första artikel', $oneArticleHtml);
        $this->assertStringNotContainsString('Nytt från redaktionen', $oneArticleHtml);

        $this->assertSame(4, substr_count($severalArticlesHtml, '<article'));
        $this->assertSame(3, substr_count($severalArticlesHtml, 'aspect-16/10'));
        $this->assertStringContainsString('grid grid-cols-[2fr_1fr_.9fr] gap-6', $severalArticlesHtml);
        $this->assertStringContainsString('Homepage story 4', $severalArticlesHtml);

        foreach ([$emptyHtml, $oneArticleHtml, $severalArticlesHtml] as $html) {
            $this->assertStringNotContainsString('rounded-[3px] bg-ink/14', $html);
            $this->assertStringNotContainsString('Manuella artiklar visas här', $html);
            $this->assertStringContainsString('De mest lästa artiklarna visas här snart.', $html);
        }

        // The preview keeps the full layout with every empty slot, so staff can see where articles will go.
        $previewHtml = $this->actingAs($admin)->get(route('admin.superblogs.preview', $empty))->assertOk()->getContent();
        $this->assertStringContainsString('grid-cols-[2fr_1fr_.9fr]', $previewHtml);
        $this->assertSame(9, substr_count($previewHtml, '<article'));
        $this->assertSame(8, substr_count($previewHtml, 'aspect-16/10'));
        $this->assertStringContainsString('Här visas din första artikel', $previewHtml);
    }

    public function test_published_homepage_and_admin_preview_render_identical_public_content(): void
    {
        $admin = User::factory()->create(['approval_status' => 'approved', 'is_super_admin' => true]);
        $superblog = $this->makeSuperblog('published', 'matching-home', $admin);
        // Every slot is filled, since the preview also draws stand-ins for empty slots and the live page does not.
        $articles = [$this->makeArticle($superblog, 'Manual home story', 'manual', 'published', true, now())];
        foreach (range(1, 8) as $number) {
            $articles[] = $this->makeArticle($superblog, "RSS home story {$number}", 'rss', 'published', true, now()->subDays($number));
        }

        $publicHtml = $this->get(route('public.superblogs.show', $superblog))
            ->assertOk()
            ->getContent();
        $previewHtml = $this->actingAs($admin)
            ->get(route('admin.superblogs.preview', $superblog))
            ->assertOk()
            ->getContent();

        preg_match('/<main.*?<\/main>/s', $publicHtml, $publicMain);
        preg_match('/<main.*?<\/main>/s', $previewHtml, $previewMain);
        $this->assertNotEmpty($publicMain);
        // The preview adds a "Redigera" link to every shown article (the manual one appears twice: lead story and
        // "Mest lästa") and links articles to the preview article page; apart from that, the content must match.
        $this->assertSame(10, substr_count($previewMain[0], 'data-preview-edit-link'));
        // The ad slot placeholder is drawn in the preview only.
        $previewAsPublic = preg_replace('/<a [^>]*data-preview-edit-link.*?<\/a>/s', '', $previewMain[0]);
        $previewAsPublic = preg_replace('/\s*<aside aria-label="Annons".*?<\/aside>/s', '', $previewAsPublic);
        foreach ($articles as $article) {
            $previewAsPublic = str_replace(
                route('admin.superblogs.preview.article', [$superblog, $article]),
                route('public.superblogs.articles.show', [$superblog, $article->published_slug]),
                $previewAsPublic,
            );
        }
        $this->assertSame(preg_replace('/\s+/', ' ', $publicMain[0]), preg_replace('/\s+/', ' ', $previewAsPublic));
    }

    public function test_only_the_admin_preview_is_kept_out_of_search_results(): void
    {
        $admin = User::factory()->create(['approval_status' => 'approved', 'is_super_admin' => true]);
        $superblog = $this->makeSuperblog('published', 'indexing-home', $admin);
        $noindex = '<meta name="robots" content="noindex, nofollow">';

        // The public page is what search engines should find, so it carries neither the tag nor the header,
        // and none of the preview's hooks for the builder's script.
        $this->get(route('public.superblogs.show', $superblog))
            ->assertOk()
            ->assertDontSee($noindex, false)
            ->assertHeaderMissing('X-Robots-Tag')
            ->assertDontSee('data-admin-preview-superblog-id', false);

        $this->actingAs($admin)->get(route('admin.superblogs.preview', $superblog))
            ->assertOk()
            ->assertSee($noindex, false)
            ->assertHeader('X-Robots-Tag', 'noindex, nofollow')
            ->assertSee('data-admin-preview-superblog-id="'.$superblog->getKey().'"', false);
    }

    public function test_selected_drafts_remain_visible_in_offline_preview_but_not_publicly(): void
    {
        $admin = User::factory()->create(['approval_status' => 'approved', 'is_super_admin' => true]);
        $superblog = $this->makeSuperblog('draft', 'offline-preview', $admin);
        $draft = $this->makeArticle($superblog, 'Selected draft preview story', 'manual', 'draft', true, null);

        $this->actingAs($admin)
            ->get(route('admin.superblogs.preview', $superblog))
            ->assertOk()
            ->assertSee($draft->title);

        $this->get(route('public.superblogs.show', $superblog))
            ->assertNotFound();
    }

    public function test_offline_preview_includes_selected_articles_beyond_the_original_homepage_slots(): void
    {
        $admin = User::factory()->create(['approval_status' => 'approved', 'is_super_admin' => true]);
        $superblog = $this->makeSuperblog('draft', 'long-offline-preview', $admin);

        foreach (range(1, 12) as $number) {
            $this->makeArticle($superblog, "Offline selected story {$number}", $number % 2 === 0 ? 'manual' : 'rss', 'draft', true, null);
        }
        $this->makeArticle($superblog, 'Offline unchecked story', 'manual', 'draft', false, null);

        $this->actingAs($admin)
            ->get(route('admin.superblogs.preview', $superblog))
            ->assertOk()
            ->assertSee('Offline selected story 12')
            ->assertSee('Offline selected story 10')
            ->assertDontSee('Offline unchecked story');
    }

    private function makeSuperblog(string $status, string $slug, ?User $owner = null): Superblog
    {
        $owner ??= User::factory()->create();
        $template = Template::create([
            'name' => "Template {$slug}",
            'is_active' => true,
        ]);

        return $owner->superblogs()->create([
            'template_id' => $template->getKey(),
            'name' => "Public {$slug}",
            'domain' => "{$slug}.test",
            'status' => $status,
            'settings' => ['theme' => 'bondebladet'],
        ]);
    }

    private function makeArticle(
        Superblog $superblog,
        string $title,
        string $sourceType,
        string $status,
        bool $selected,
        ?DateTimeInterface $publishedAt,
    ): Article {
        static $number = 0;
        $number++;
        $slug = 'article-'.$number;

        $article = $superblog->articles()->create([
            'title' => $title,
            'slug' => $slug,
            'content' => "Content for {$title}",
            'source_type' => $sourceType,
            'status' => $status,
            'is_selected_for_publication' => $selected,
            'published_at' => $publishedAt,
        ]);

        return $this->snapshotPublishedArticle($article);
    }
}
