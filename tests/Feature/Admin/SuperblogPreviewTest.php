<?php

namespace Tests\Feature\Admin;

use Illuminate\Foundation\Testing\RefreshDatabase;
use InvalidArgumentException;
use Tests\Concerns\CreatesPublishedArticleSnapshots;
use Tests\Concerns\CreatesSuperblogs;
use Tests\TestCase;

class SuperblogPreviewTest extends TestCase
{
    use CreatesPublishedArticleSnapshots, CreatesSuperblogs, RefreshDatabase;

    public function test_users_without_access_cannot_see_the_preview(): void
    {
        $admin = $this->makeUser(approved: true, superAdmin: true);
        $staff = $this->makeUser(approved: true);
        $superblog = $this->makeSuperblog($admin);

        $this->actingAs($staff)->get(route('admin.superblogs.preview', $superblog))
            ->assertForbidden();
    }

    public function test_guests_are_sent_to_the_login_page(): void
    {
        $superblog = $this->makeSuperblog($this->makeUser(approved: true, superAdmin: true));

        $this->get(route('admin.superblogs.preview', $superblog))
            ->assertRedirect(route('login'));
    }

    public function test_admin_sees_the_news_home_template_without_indexing(): void
    {
        $admin = $this->makeUser(approved: true, superAdmin: true);
        $superblog = $this->makeSuperblog($admin);

        $this->actingAs($admin)->get(route('admin.superblogs.preview', $superblog))
            ->assertOk()
            ->assertViewIs('templates.news.home')
            ->assertSee('<span data-live-name>Dagens Budbärare</span>', false)
            ->assertHeader('X-Robots-Tag', 'noindex, nofollow');
    }

    public function test_the_templates_site_from_the_registry_is_shown(): void
    {
        $admin = $this->makeUser(approved: true, superAdmin: true);
        $superblog = $this->makeSuperblog($admin);
        $superblog->template->forceFill(['seed_key' => 'template-classic'])->save();
        // A folder that does not exist: the error names the view, which shows the registry was read.
        config(['templates.list.template-classic.site' => 'templates.registry-check']);

        $this->withoutExceptionHandling();
        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('View [templates.registry-check.home] not found.');

        $this->actingAs($admin)->get(route('admin.superblogs.preview', $superblog));
    }

    public function test_a_template_missing_from_the_registry_gets_the_default_templates_site(): void
    {
        $admin = $this->makeUser(approved: true, superAdmin: true);
        // An unknown stable key falls back to the registry default.
        $superblog = $this->makeSuperblog($admin);
        config(['templates.list.template-modern.site' => 'templates.news']);

        $this->actingAs($admin)->get(route('admin.superblogs.preview', $superblog))
            ->assertOk()
            ->assertViewIs('templates.news.home');

        $superblog->template->forceFill(['seed_key' => 'unknown-template'])->save();

        $this->get(route('admin.superblogs.preview', $superblog))
            ->assertOk()
            ->assertViewIs('templates.news.home');
    }

    public function test_classic_gets_its_own_front_page_and_modern_keeps_its_own(): void
    {
        $admin = $this->makeUser(approved: true, superAdmin: true);
        $superblog = $this->makeSuperblog($admin);
        $superblog->template->forceFill(['seed_key' => 'template-classic'])->save();

        // What the page itself contains (one H1, the name in two places, nothing made up) is tested in
        // ClassicFrontPageTest; this test covers which view the preview picks and how it is kept out of search.
        $this->actingAs($admin)->get(route('admin.superblogs.preview', $superblog))
            ->assertOk()
            ->assertViewIs('templates.classic.home')
            ->assertHeader('X-Robots-Tag', 'noindex, nofollow')
            ->assertSee('<meta name="robots" content="noindex, nofollow">', false)
            // The builder's script finds the preview by this id, to reload it when an article is deleted.
            ->assertSee('data-admin-preview-superblog-id="'.$superblog->getKey().'"', false)
            ->assertSee('<span data-live-name>Dagens Budbärare</span>', false);

        $superblog->template->forceFill(['seed_key' => 'template-modern'])->save();

        $this->get(route('admin.superblogs.preview', $superblog))
            ->assertOk()
            ->assertViewIs('templates.news.home');
    }

    public function test_missing_or_unknown_theme_falls_back_to_the_first_theme(): void
    {
        $admin = $this->makeUser(approved: true, superAdmin: true);
        $superblog = $this->makeSuperblog($admin);

        $this->actingAs($admin)->get(route('admin.superblogs.preview', $superblog))
            ->assertSee('data-theme="bondebladet"', false);

        $superblog->update(['settings' => ['theme' => ['name' => 'okant']]]);

        $this->get(route('admin.superblogs.preview', $superblog))
            ->assertSee('data-theme="bondebladet"', false);
    }

    public function test_without_a_saved_theme_the_templates_theme_is_used(): void
    {
        $admin = $this->makeUser(approved: true, superAdmin: true);
        $superblog = $this->makeSuperblog($admin);
        $superblog->template->forceFill(['seed_key' => 'template-classic'])->save();

        $this->actingAs($admin)->get(route('admin.superblogs.preview', $superblog))
            ->assertSee('data-theme="budbararen"', false)
            ->assertDontSee('data-theme="bondebladet"', false);

        // A saved theme still wins over the template's theme.
        $superblog->update(['settings' => ['theme' => ['name' => 'techenspraket']]]);

        $this->get(route('admin.superblogs.preview', $superblog))
            ->assertSee('data-theme="techenspraket"', false)
            ->assertDontSee('data-theme="budbararen"', false);
    }

    public function test_an_inactive_assigned_template_still_renders_in_the_admin_preview(): void
    {
        $admin = $this->makeUser(approved: true, superAdmin: true);
        $superblog = $this->makeSuperblog($admin);
        $superblog->template->forceFill(['seed_key' => 'template-classic'])->save();
        $superblog->template->update(['is_active' => false]);

        $this->actingAs($admin)->get(route('admin.superblogs.preview', $superblog))
            ->assertOk()
            ->assertViewIs('templates.classic.home')
            ->assertSee('data-theme="budbararen"', false);
    }

    public function test_saved_theme_is_used_in_the_preview(): void
    {
        $admin = $this->makeUser(approved: true, superAdmin: true);
        $superblog = $this->makeSuperblog($admin);
        $superblog->update(['settings' => ['theme' => ['name' => 'techenspraket']]]);

        $this->actingAs($admin)->get(route('admin.superblogs.preview', $superblog))
            ->assertSee('data-theme="techenspraket"', false)
            ->assertDontSee('data-theme="bondebladet"', false);
    }

    public function test_published_superblog_preview_uses_live_articles_and_excludes_drafts(): void
    {
        $admin = $this->makeUser(approved: true, superAdmin: true);
        $superblog = $this->makeSuperblog($admin);
        $superblog->update(['status' => 'published']);
        $published = $superblog->articles()->create([
            'title' => 'Published home preview article',
            'slug' => 'published-home-preview-article',
            'content' => 'Live article content.',
            'source_type' => 'manual',
            'status' => 'published',
            'is_selected_for_publication' => true,
            'published_at' => now(),
        ]);
        $published = $this->snapshotPublishedArticle($published);
        $superblog->articles()->create([
            'title' => 'Draft must stay hidden',
            'slug' => 'draft-must-stay-hidden',
            'content' => 'Draft content.',
            'source_type' => 'manual',
            'status' => 'draft',
        ]);

        $this->actingAs($admin)
            ->get(route('admin.superblogs.preview', $superblog))
            ->assertOk()
            ->assertSee('Published home preview article')
            ->assertSee(route('admin.superblogs.preview.article', [$superblog, $published]), false)
            ->assertDontSee('Draft must stay hidden')
            ->assertDontSee('Här visas din första artikel');
    }

    public function test_preview_links_each_article_to_its_editor_but_the_public_site_does_not(): void
    {
        $admin = $this->makeUser(approved: true, superAdmin: true);
        $superblog = $this->makeSuperblog($admin);
        $superblog->update(['status' => 'published', 'domain' => 'dagensbudbarare.se']);
        $articles = collect(range(1, 4))->map(fn (int $number) => $this->snapshotPublishedArticle($superblog->articles()->create([
            'title' => "Editable preview article {$number}",
            'slug' => "editable-preview-article-{$number}",
            'content' => 'Live article content.',
            'source_type' => 'manual',
            'status' => 'published',
            'is_selected_for_publication' => true,
            'published_at' => now()->subMinutes($number),
        ])));

        foreach (['template-modern', 'template-classic', 'template-rutor', 'template-aventyr', 'template-inredning'] as $seedKey) {
            $superblog->template->forceFill(['seed_key' => $seedKey])->save();

            $preview = $this->actingAs($admin)->get(route('admin.superblogs.preview', $superblog))->assertOk();
            foreach ($articles as $article) {
                $preview->assertSee('href="'.route('admin.superblogs.articles.edit', [$superblog, $article]).'" target="_top"', false);
            }

            $this->get(route('public.superblogs.show', $superblog))
                ->assertOk()
                ->assertSee('Editable preview article 1')
                ->assertDontSee('data-preview-edit-link', false)
                ->assertDontSee(route('admin.superblogs.articles.edit', [$superblog, $articles->first()]), false);
        }
    }

    public function test_preview_article_page_shows_the_live_version_of_a_published_superblog(): void
    {
        $admin = $this->makeUser(approved: true, superAdmin: true);
        $superblog = $this->makeSuperblog($admin);
        $superblog->update(['status' => 'published', 'domain' => 'dagensbudbarare.se']);
        $article = $this->snapshotPublishedArticle($superblog->articles()->create([
            'title' => 'Live preview title',
            'slug' => 'live-preview-title',
            'content' => '<p>Live preview body.</p>',
            'source_type' => 'manual',
            'status' => 'published',
            'is_selected_for_publication' => true,
            'published_at' => now(),
        ]));
        // A saved but unpublished edit must stay out of the preview of a live Superblog.
        $article->update(['title' => 'Unpublished working title']);

        $this->actingAs($admin)
            ->get(route('admin.superblogs.preview.article', [$superblog, $article]))
            ->assertOk()
            ->assertHeader('X-Robots-Tag', 'noindex, nofollow')
            ->assertSee('<meta name="robots" content="noindex, nofollow">', false)
            ->assertSee('Live preview title')
            ->assertDontSee('Unpublished working title')
            ->assertSee('href="'.route('admin.superblogs.preview', $superblog).'"', false)
            ->assertSee('href="'.route('admin.superblogs.articles.edit', [$superblog, $article]).'" target="_top"', false);

        // The public page links home to the public homepage and has no preview-only parts.
        $this->get(route('public.superblogs.articles.show', [$superblog, $article->published_slug]))
            ->assertOk()
            ->assertSee('href="'.route('public.superblogs.show', $superblog).'"', false)
            ->assertSee('Dagens Budbärare')
            ->assertDontSee('data-preview-edit-link', false)
            ->assertDontSee('<meta name="robots"', false)
            ->assertDontSee(route('admin.superblogs.preview', $superblog), false);
    }

    public function test_preview_article_page_of_an_offline_superblog_shows_only_selected_working_articles(): void
    {
        $admin = $this->makeUser(approved: true, superAdmin: true);
        $superblog = tap($this->makeSuperblog($admin))->update(['domain' => 'dagensbudbarare.se']);
        $selected = $superblog->articles()->create([
            'title' => 'Selected working draft',
            'slug' => 'selected-working-draft',
            'content' => '<p>Draft body.</p>',
            'source_type' => 'manual',
            'status' => 'draft',
            'is_selected_for_publication' => true,
        ]);
        $unselected = $superblog->articles()->create([
            'title' => 'Unselected draft',
            'slug' => 'unselected-draft',
            'content' => '<p>Hidden body.</p>',
            'source_type' => 'manual',
            'status' => 'draft',
            'is_selected_for_publication' => false,
        ]);
        $otherSuperblog = $admin->superblogs()->create([
            'template_id' => $superblog->template_id,
            'name' => 'Annan blogg',
        ]);

        $this->actingAs($admin)
            ->get(route('admin.superblogs.preview.article', [$superblog, $selected]))
            ->assertOk()
            ->assertSee('Selected working draft')
            ->assertSee('Draft body.');

        $this->get(route('admin.superblogs.preview.article', [$superblog, $unselected]))->assertNotFound();
        $this->get(route('admin.superblogs.preview.article', [$otherSuperblog, $selected]))->assertNotFound();
        $this->get(route('public.superblogs.articles.show', [$superblog, $selected->slug]))->assertNotFound();

        $this->actingAs($this->makeUser(approved: true))
            ->get(route('admin.superblogs.preview.article', [$superblog, $selected]))
            ->assertForbidden();
    }

    public function test_offline_preview_shows_checked_articles_after_saving_selection(): void
    {
        $admin = $this->makeUser(approved: true, superAdmin: true);
        $superblog = $this->makeSuperblog($admin);
        $article = $superblog->articles()->create([
            'title' => 'Offline preview article',
            'slug' => 'offline-preview-article',
            'content' => 'This remains a private preview.',
            'source_type' => 'manual',
            'status' => 'draft',
            'is_selected_for_publication' => false,
            'published_at' => null,
        ]);
        $unselectedArticle = $superblog->articles()->create([
            'title' => 'Unchecked offline preview article',
            'slug' => 'unchecked-offline-preview-article',
            'content' => 'This must not appear in the preview.',
            'source_type' => 'manual',
            'status' => 'draft',
            'is_selected_for_publication' => true,
            'published_at' => null,
        ]);
        $article = $this->snapshotPublishedArticle($article);
        $unselectedArticle = $this->snapshotPublishedArticle($unselectedArticle);

        $this->actingAs($admin)
            ->put(route('admin.superblogs.articles.selection.update', $superblog), [
                'visible_article_ids' => [$article->getKey(), $unselectedArticle->getKey()],
                'selected_article_ids' => [$article->getKey()],
            ])
            ->assertRedirect();

        $this->assertSame('draft', $article->fresh()->status);
        $this->assertNull($article->fresh()->published_at);
        $this->assertFalse($unselectedArticle->fresh()->is_selected_for_publication);
        $this->assertTrue($article->fresh()->is_selected_for_publication);

        $this->get(route('admin.superblogs.preview', $superblog))
            ->assertOk()
            ->assertSee('Offline preview article')
            ->assertSee(route('admin.superblogs.preview.article', [$superblog, $article]), false)
            ->assertDontSee($unselectedArticle->title)
            ->assertDontSee(route('admin.superblogs.preview.article', [$superblog, $unselectedArticle]), false);
    }

    public function test_offline_preview_uses_the_private_admin_image_route_for_selected_drafts(): void
    {
        $admin = $this->makeUser(approved: true, superAdmin: true);
        $superblog = tap($this->makeSuperblog($admin))->update(['domain' => 'dagensbudbarare.se']);
        $article = $superblog->articles()->create([
            'title' => 'Offline story with image',
            'slug' => 'offline-story-with-image',
            'content' => 'Draft content for preview.',
            'source_type' => 'manual',
            'status' => 'draft',
            'is_selected_for_publication' => true,
        ]);
        $article->image()->create([
            'path' => "articles/{$article->getKey()}/cover.jpg",
            'filename' => 'cover.jpg',
            'mime_type' => 'image/jpeg',
            'alt_text' => 'Preview-only image',
        ]);
        $adminImageUrl = route('admin.superblogs.articles.image', [$superblog, $article]);

        $this->actingAs($admin)
            ->get(route('admin.superblogs.preview', $superblog))
            ->assertOk()
            ->assertSee('src="'.$adminImageUrl.'"', false)
            ->assertSee('alt="Preview-only image"', false)
            ->assertDontSee(route('public.superblogs.articles.image', [$superblog, $article->slug]), false);
    }

    public function test_preview_timeline_keeps_manual_and_rss_articles_in_chronological_order(): void
    {
        $admin = $this->makeUser(approved: true, superAdmin: true);
        $superblog = $this->makeSuperblog($admin);
        $superblog->update(['status' => 'published']);
        $olderManual = $superblog->articles()->create([
            'title' => 'Older manual article',
            'slug' => 'older-manual-article',
            'content' => 'Manual article body.',
            'source_type' => 'manual',
            'status' => 'published',
            'is_selected_for_publication' => true,
            'published_at' => now()->subDays(2),
        ]);
        $olderManual = $this->snapshotPublishedArticle($olderManual);
        $newerRss = $superblog->articles()->create([
            'title' => 'Newest RSS article',
            'slug' => 'newest-rss-article',
            'content' => 'RSS article body.',
            'source_type' => 'rss',
            'status' => 'published',
            'is_selected_for_publication' => true,
            'published_at' => now()->subDay(),
        ]);
        $newerRss = $this->snapshotPublishedArticle($newerRss);

        $html = $this->actingAs($admin)
            ->get(route('admin.superblogs.preview', $superblog))
            ->assertOk()
            ->getContent();
        // The timeline only: the manual article also runs in the "Aktuellt just nu" ticker above it.
        $html = substr($html, strpos($html, '<section aria-label="Förstasidan"'));

        $newerPosition = strpos($html, $newerRss->title);
        $olderPosition = strpos($html, $olderManual->title);

        $this->assertNotFalse($newerPosition);
        $this->assertNotFalse($olderPosition);
        $this->assertLessThan($olderPosition, $newerPosition);
    }

    public function test_most_read_section_shows_only_published_selected_manual_articles_in_newest_first_order(): void
    {
        $admin = $this->makeUser(approved: true, superAdmin: true);
        $superblog = $this->makeSuperblog($admin);
        $superblog->update(['status' => 'published']);

        $olderManual = $superblog->articles()->create([
            'title' => 'Older manual sidebar article',
            'slug' => 'older-manual-sidebar-article',
            'content' => 'Older manual content.',
            'source_type' => 'manual',
            'status' => 'published',
            'is_selected_for_publication' => true,
            'published_at' => now()->subDays(2),
        ]);
        $olderManual = $this->snapshotPublishedArticle($olderManual);
        $newerManual = $superblog->articles()->create([
            'title' => 'Newer manual sidebar article',
            'slug' => 'newer-manual-sidebar-article',
            'content' => 'Newer manual content.',
            'source_type' => 'manual',
            'status' => 'published',
            'is_selected_for_publication' => true,
            'published_at' => now()->subDay(),
        ]);
        $newerManual = $this->snapshotPublishedArticle($newerManual);
        $rssArticle = $superblog->articles()->create([
            'title' => 'RSS sidebar article must be excluded',
            'slug' => 'rss-sidebar-article-must-be-excluded',
            'content' => 'RSS content.',
            'source_type' => 'rss',
            'status' => 'published',
            'is_selected_for_publication' => true,
            'published_at' => now(),
        ]);
        $rssArticle = $this->snapshotPublishedArticle($rssArticle);
        $unselectedManual = $superblog->articles()->create([
            'title' => 'Unselected manual sidebar article must be excluded',
            'slug' => 'unselected-manual-sidebar-article-must-be-excluded',
            'content' => 'Unselected content.',
            'source_type' => 'manual',
            'status' => 'published',
            'is_selected_for_publication' => false,
            'published_at' => now(),
        ]);
        $unselectedManual = $this->snapshotPublishedArticle($unselectedManual);
        $undatedManual = $superblog->articles()->create([
            'title' => 'Undated manual sidebar article must be excluded',
            'slug' => 'undated-manual-sidebar-article-must-be-excluded',
            'content' => 'Undated content.',
            'source_type' => 'manual',
            'status' => 'published',
            'is_selected_for_publication' => true,
            'published_at' => null,
        ]);
        $undatedManual = $this->snapshotPublishedArticle($undatedManual);
        $draftManual = $superblog->articles()->create([
            'title' => 'Draft manual sidebar article must be excluded',
            'slug' => 'draft-manual-sidebar-article-must-be-excluded',
            'content' => 'Draft content.',
            'source_type' => 'manual',
            'status' => 'draft',
            'is_selected_for_publication' => true,
            'published_at' => now(),
        ]);
        $draftManual = $this->snapshotPublishedArticle($draftManual);

        $response = $this->actingAs($admin)
            ->get(route('admin.superblogs.preview', $superblog))
            ->assertOk()
            ->assertSee('Mest lästa artiklar just nu');

        preg_match('/<aside aria-labelledby="latest-sidebar-heading".*?<\/aside>/s', $response->getContent(), $match);
        $this->assertNotEmpty($match);
        $sidebar = $match[0];

        $newerPosition = strpos($sidebar, $newerManual->title);
        $olderPosition = strpos($sidebar, $olderManual->title);
        $this->assertNotFalse($newerPosition);
        $this->assertNotFalse($olderPosition);
        $this->assertLessThan($olderPosition, $newerPosition);
        $this->assertStringContainsString(route('admin.superblogs.preview.article', [$superblog, $newerManual]), $sidebar);

        foreach ([$rssArticle, $unselectedManual, $undatedManual, $draftManual] as $excludedArticle) {
            $this->assertStringNotContainsString($excludedArticle->title, $sidebar);
        }
    }
}
