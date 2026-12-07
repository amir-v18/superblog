<?php

namespace Tests\Feature\Admin;

use App\Models\Superblog;
use App\Models\Template;
use App\Models\User;
use App\Support\Theme;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Tests\TestCase;

class DashboardTest extends TestCase
{
    use RefreshDatabase;

    public function test_superblogs_are_grouped_by_status_with_counts(): void
    {
        $admin = $this->makeUser(approved: true, superAdmin: true);
        $live = $this->makeSuperblog($admin, 'Live Blog', 'published');
        $this->makeSuperblog($admin, 'Draft Blog', 'draft');

        $live->rssSources()->create(['name' => 'Feed', 'url' => 'https://example.com/feed']);
        $this->makeArticle($live, 'published-one', 'published');
        $this->makeArticle($live, 'draft-one', 'draft');

        $response = $this->actingAs($admin)->get(route('admin.dashboard'))->assertOk();

        $this->assertSame(['Live Blog'], $response->viewData('published')->pluck('name')->all());
        $this->assertSame(['Draft Blog'], $response->viewData('drafts')->pluck('name')->all());
        $this->assertTrue($response->viewData('isAdmin'));
        $response->assertSee('Publicerade magasin')->assertSee('Under uppbyggnad');
        $adminNavigation = Str::between($response->getContent(), '<nav aria-label="Huvudmeny"', '</nav>');
        $this->assertStringContainsString('Publicerade', $adminNavigation);
        $this->assertStringContainsString('Under uppbyggnad', $adminNavigation);
        $this->assertSame(3, substr_count($adminNavigation, 'data-nav-group="'));
        $this->assertSame(3, substr_count($adminNavigation, 'data-nav-toggle aria-expanded="false"'));
        $this->assertStringContainsString('href="'.route('admin.superblogs.drafts').'"', $adminNavigation);
        $this->assertStringNotContainsString('Visa alla', $adminNavigation);
        $this->assertStringContainsString('href="'.route('admin.staff.index').'"', $adminNavigation);
        $this->assertStringContainsString('href="'.route('admin.templates.index').'"', $adminNavigation);
        $this->assertStringContainsString('href="'.route('admin.superblogs.published').'"', $adminNavigation);

        $card = $response->viewData('published')->first();
        $this->assertSame(1, $card->rss_sources_count);
        $this->assertSame(1, $card->published_articles_count);
    }

    public function test_admin_sidebar_badges_pending_staff_and_keeps_the_current_group_marked(): void
    {
        $admin = $this->makeUser(approved: true, superAdmin: true);
        $this->makeUser();
        $this->makeUser();
        $draft = $this->makeSuperblog($admin, 'Current Draft', 'draft');

        $navigation = Str::between(
            $this->actingAs($admin)->get(route('admin.superblogs.edit', $draft))->assertOk()->getContent(),
            '<nav aria-label="Huvudmeny"',
            '</nav>',
        );

        // Two accounts wait for approval.
        $this->assertMatchesRegularExpression('#href="'.preg_quote(route('admin.staff.index'), '#').'".*?>2<span class="sr-only"> konton väntar på godkännande</span>#s', $navigation);
        // The group holding the open magazine is marked, so app.js never closes it.
        $this->assertMatchesRegularExpression('/data-nav-group="under-uppbyggnad"\s+data-nav-group-current/', $navigation);
        $this->assertDoesNotMatchRegularExpression('/data-nav-group="publicerade"\s+data-nav-group-current/', $navigation);
        $this->assertStringContainsString('aria-current="page"', Str::after($navigation, 'data-nav-group="under-uppbyggnad"'));
    }

    public function test_staff_only_see_assigned_superblogs(): void
    {
        $admin = $this->makeUser(approved: true, superAdmin: true);
        $staff = $this->makeUser(approved: true);
        $assignedLive = $this->makeSuperblog($admin, 'Assigned Live Blog', 'published');
        $assignedDraft = $this->makeSuperblog($admin, 'Assigned Draft Blog', 'draft');
        $this->makeSuperblog($admin, 'Other Blog', 'published');
        $assignedLive->staff()->attach($staff);
        $assignedDraft->staff()->attach($staff);

        $response = $this->actingAs($staff)->get(route('admin.dashboard'))
            ->assertOk()
            ->assertSee('Assigned Live Blog')
            ->assertSee('Assigned Draft Blog')
            ->assertDontSee('Other Blog')
            ->assertDontSee('Publicerade magasin')
            ->assertDontSee('Under uppbyggnad');

        $editorNavigation = Str::between($response->getContent(), '<nav aria-label="Huvudmeny"', '</nav>');
        $this->assertSame(1, substr_count($editorNavigation, 'href="'.route('admin.dashboard').'"'));
        $this->assertStringNotContainsString('Publicerade', $editorNavigation);
        $this->assertStringNotContainsString('data-nav-group', $editorNavigation);
        $this->assertStringNotContainsString('href="'.route('admin.staff.index').'"', $editorNavigation);
        $this->assertStringNotContainsString('href="'.route('admin.templates.index').'"', $editorNavigation);
        $this->assertStringNotContainsString('href="'.route('admin.superblogs.published').'"', $editorNavigation);
        $this->assertStringNotContainsString('href="'.route('admin.superblogs.drafts').'"', $editorNavigation);

        $this->assertFalse($response->viewData('isAdmin'));
        $this->assertEqualsCanonicalizing(
            ['Assigned Draft Blog', 'Assigned Live Blog'],
            $response->viewData('superblogs')->pluck('name')->all(),
        );
    }

    public function test_create_modal_is_shown_only_to_users_who_can_create(): void
    {
        $admin = $this->makeUser(approved: true, superAdmin: true);
        $staff = $this->makeUser(approved: true);
        $template = Template::create([
            'name' => 'News',
            'slug' => 'news',
            'layout' => 'layouts.public',
            'is_active' => true,
        ]);

        // A single active template is preselected.
        $this->actingAs($admin)->get(route('admin.dashboard'))
            ->assertOk()
            ->assertSee('id="create-superblog"', false)
            ->assertSee('value="'.$template->id.'" required checked', false);

        $this->actingAs($staff)->get(route('admin.dashboard'))
            ->assertOk()
            ->assertDontSee('id="create-superblog"', false);
    }

    public function test_creating_a_superblog_opens_it(): void
    {
        $admin = $this->makeUser(approved: true, superAdmin: true);
        $template = Template::create([
            'name' => 'News',
            'slug' => 'news',
            'layout' => 'layouts.public',
            'is_active' => true,
        ]);
        $existingSettings = ['theme' => ['name' => 'bondebladet', 'primary' => '#123456']];
        $existing = $admin->superblogs()->create([
            'template_id' => $template->id,
            'name' => 'Existing Blog',
            'slug' => 'existing-blog',
            'settings' => $existingSettings,
        ]);

        $response = $this->actingAs($admin)->post(route('admin.superblogs.store'), [
            '_form' => 'create-superblog',
            'name' => 'Dagens Budbärare',
            'template_id' => $template->id,
        ]);

        $superblog = Superblog::where('slug', 'dagens-budbarare')->firstOrFail();
        $response->assertRedirect(route('admin.superblogs.edit', $superblog));
        $this->assertSame('dagens-budbarare', $superblog->slug);
        $this->assertNull($superblog->domain);
        $this->assertSame(['theme' => ['name' => Theme::DEFAULT]], $superblog->settings);
        $this->assertSame($existingSettings, $existing->fresh()->settings);
        $this->assertSame(1, Template::count());
    }

    public function test_card_strip_uses_the_saved_theme(): void
    {
        $admin = $this->makeUser(approved: true, superAdmin: true);
        $this->makeSuperblog($admin, 'Themed Blog', 'draft')
            ->update(['settings' => ['theme' => ['name' => 'techenspraket']]]);
        $this->makeSuperblog($admin, 'Plain Blog', 'draft');
        $this->makeSuperblog($admin, 'Broken Blog', 'draft')
            ->update(['settings' => ['theme' => ['name' => 'hackat']]]);

        $response = $this->actingAs($admin)->get(route('admin.dashboard'))
            ->assertOk()
            ->assertSee('data-theme="techenspraket"', false)
            ->assertDontSee('data-theme="hackat"', false)
            ->assertSee('h-2 bg-studio-line', false);

        // Only the valid theme gets a themed strip; the other two fall back to the neutral one.
        // Counted from the card sections only: the sidebar's theme dots (before) and the layout's
        // create modal (after </main>) are left out.
        $cards = Str::between($response->getContent(), 'id="published-heading"', '</main>');
        $this->assertSame(1, substr_count($cards, 'data-theme='));
    }

    public function test_draft_card_shows_the_template_name(): void
    {
        $admin = $this->makeUser(approved: true, superAdmin: true);
        // Inactive, so the create modal does not list it and the name can only come from the card.
        $template = Template::create([
            'name' => 'Gammal mall',
            'slug' => 'gammal-mall',
            'layout' => 'layouts.public',
            'is_active' => false,
        ]);
        $admin->superblogs()->create([
            'template_id' => $template->id,
            'name' => 'Draft Blog',
            'slug' => 'draft-blog',
            'status' => 'draft',
        ]);

        $this->actingAs($admin)->get(route('admin.dashboard'))
            ->assertOk()
            ->assertSee('Gammal mall');
    }

    public function test_admin_pages_are_swedish_and_not_indexed(): void
    {
        $admin = $this->makeUser(approved: true, superAdmin: true);

        $this->actingAs($admin)->get(route('admin.dashboard'))
            ->assertOk()
            ->assertSee('<html lang="sv">', false)
            ->assertSee('<meta name="robots" content="noindex, nofollow">', false);
    }

    public function test_assigned_editor_can_open_the_blog_and_see_the_read_only_rss_content_link(): void
    {
        $admin = $this->makeUser(approved: true, superAdmin: true);
        $editor = $this->makeUser(approved: true);
        $superblog = $this->makeSuperblog($admin, 'Assigned Blog', 'draft');
        $superblog->staff()->attach($editor);

        $response = $this->actingAs($editor)->get(route('admin.dashboard'))
            ->assertOk()
            ->assertSee(route('admin.superblogs.edit', [$superblog, 'flik' => 'innehall']), false)
            ->assertSee(route('admin.superblogs.rss-sources.index', $superblog), false)
            ->assertSee('RSS-innehåll');

        $sidebar = Str::before($response->getContent(), '<main id="main"');
        $this->assertSame(1, preg_match_all('#Översikt\s*</a>#u', $sidebar));
        $this->assertStringNotContainsString('Publicerade', $sidebar);
        $this->assertStringNotContainsString('Under uppbyggnad', $sidebar);
        $this->assertStringNotContainsString('data-nav-group', $sidebar);
        $this->assertStringNotContainsString($superblog->name, $sidebar);
    }

    public function test_unapproved_users_cannot_open_the_dashboard(): void
    {
        $this->actingAs($this->makeUser())->get(route('admin.dashboard'))->assertForbidden();
    }

    private function makeSuperblog(User $owner, string $name, string $status): Superblog
    {
        $template = Template::firstOrCreate(['slug' => 'default'], [
            'name' => 'Default',
            'layout' => 'layouts.public',
            'is_active' => true,
        ]);

        return $owner->superblogs()->create([
            'template_id' => $template->id,
            'name' => $name,
            'slug' => str($name)->slug(),
            'status' => $status,
        ]);
    }

    private function makeArticle(Superblog $superblog, string $slug, string $status): void
    {
        $superblog->articles()->create([
            'title' => $slug,
            'slug' => $slug,
            'content' => 'Content',
            'source_type' => 'manual',
            'status' => $status,
        ]);
    }

    private function makeUser(bool $approved = false, bool $superAdmin = false): User
    {
        $user = User::factory()->create();
        $user->approval_status = $approved ? 'approved' : 'pending';
        $user->is_super_admin = $superAdmin;
        $user->save();

        return $user;
    }
}
