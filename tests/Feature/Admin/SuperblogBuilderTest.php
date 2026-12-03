<?php

namespace Tests\Feature\Admin;

use App\Models\Template;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\CreatesSuperblogs;
use Tests\TestCase;

class SuperblogBuilderTest extends TestCase
{
    use CreatesSuperblogs, RefreshDatabase;

    public function test_builder_shows_the_basics_tab_by_default_and_the_appearance_tab_on_request(): void
    {
        $admin = $this->makeUser(approved: true, superAdmin: true);
        $superblog = $this->makeSuperblog($admin);

        // The creation modal keeps its template choice; the existing builder only displays its assigned template.
        $basics = $this->actingAs($admin)->get(route('admin.superblogs.edit', $superblog))
            ->assertOk()
            ->assertSee('id="name"', false)
            ->assertSee('id="domain" name="domain"', false)
            ->assertSee('id="slug" name="slug"', false)
            ->assertSee('Vald mall')
            ->assertSee('News')
            ->assertDontSee('name="theme"', false);
        $this->assertSame(1, substr_count($basics->getContent(), 'name="template_id"'));

        // The only domain field left on this tab is the modal's.
        $appearance = $this->get(route('admin.superblogs.edit', [$superblog, 'flik' => 'utseende']))
            ->assertOk()
            ->assertSee('name="theme"', false)
            ->assertSee('id="create-domain" name="domain"', false);
        $this->assertSame(1, substr_count($appearance->getContent(), 'name="domain"'));
    }

    public function test_saving_keeps_slug_and_description_and_stays_in_the_builder(): void
    {
        $admin = $this->makeUser(approved: true, superAdmin: true);
        $superblog = $this->makeSuperblog($admin);

        // The Grund form no longer sends template_id; it only shows the assigned template.
        $this->actingAs($admin)->put(route('admin.superblogs.update', $superblog), [
            'name' => 'Nya Budbäraren',
            'slug' => 'dagens-budbarare',
            'domain' => 'nyabudbararen.se',
        ])->assertRedirect(route('admin.superblogs.edit', $superblog));

        $this->assertDatabaseHas('superblogs', [
            'id' => $superblog->id,
            'name' => 'Nya Budbäraren',
            'slug' => 'dagens-budbarare',
            'domain' => 'nyabudbararen.se',
            'description' => 'Behålls',
        ]);
    }

    public function test_an_existing_superblog_can_be_updated_without_template_id_even_if_its_template_is_inactive(): void
    {
        $admin = $this->makeUser(approved: true, superAdmin: true);
        $superblog = $this->makeSuperblog($admin);
        $templateId = $superblog->template_id;
        $superblog->template->update(['is_active' => false]);

        $this->actingAs($admin)->put(route('admin.superblogs.update', $superblog), [
            'name' => 'Updated while inactive',
            'slug' => $superblog->slug,
        ])->assertRedirect(route('admin.superblogs.edit', $superblog));

        $this->assertDatabaseHas('superblogs', [
            'id' => $superblog->id,
            'name' => 'Updated while inactive',
            'template_id' => $templateId,
        ]);
    }

    public function test_a_superblog_template_cannot_be_changed_through_a_manually_submitted_update(): void
    {
        $admin = $this->makeUser(approved: true, superAdmin: true);
        $superblog = $this->makeSuperblog($admin);
        $otherTemplate = Template::create([
            'name' => 'Other template',
            'slug' => 'other-template',
            'layout' => 'layouts.public',
            'is_active' => true,
        ]);

        $this->actingAs($admin)->put(route('admin.superblogs.update', $superblog), [
            'name' => $superblog->name,
            'slug' => $superblog->slug,
            'template_id' => $otherTemplate->id,
        ])->assertSessionHasErrors('template_id');

        $this->assertDatabaseHas('superblogs', [
            'id' => $superblog->id,
            'template_id' => $superblog->template_id,
        ]);
    }

    public function test_changing_the_domain_moves_the_public_homepage_to_it(): void
    {
        $admin = $this->makeUser(approved: true, superAdmin: true);
        $superblog = $this->makeSuperblog($admin);
        $superblog->update(['status' => 'published', 'domain' => 'dagensbudbarare.se']);

        $this->actingAs($admin)->put(route('admin.superblogs.update', $superblog), [
            'name' => $superblog->name,
            'slug' => $superblog->slug,
            'domain' => 'nyabudbararen.se',
            'template_id' => $superblog->template_id,
        ])->assertRedirect(route('admin.superblogs.edit', $superblog));

        $this->assertSame('nyabudbararen.se', $superblog->refresh()->domain);
        $this->get('https://dagensbudbarare.se/')->assertNotFound();
        $this->get('/superblogs/dagens-budbarare')->assertNotFound();
        $this->get(route('public.superblogs.show', $superblog))
            ->assertOk()
            ->assertSee($superblog->name);
    }

    public function test_slug_is_required_when_editing_and_must_be_unique(): void
    {
        $admin = $this->makeUser(approved: true, superAdmin: true);
        $superblog = $this->makeSuperblog($admin);
        $anotherSuperblog = $admin->superblogs()->create([
            'template_id' => $superblog->template_id,
            'name' => 'Another blog',
            'slug' => 'another-blog',
        ]);

        $this->actingAs($admin)->put(route('admin.superblogs.update', $superblog), [
            'name' => $superblog->name,
            'slug' => '',
            'template_id' => $superblog->template_id,
        ])->assertSessionHasErrors('slug');

        $this->put(route('admin.superblogs.update', $superblog), [
            'name' => $superblog->name,
            'slug' => $anotherSuperblog->slug,
            'template_id' => $superblog->template_id,
        ])->assertSessionHasErrors('slug');

        $this->assertDatabaseHas('superblogs', [
            'id' => $superblog->id,
            'slug' => 'dagens-budbarare',
        ]);
    }

    public function test_a_legacy_superblog_with_an_empty_slug_can_be_repaired_without_changing_other_slugs(): void
    {
        $admin = $this->makeUser(approved: true, superAdmin: true);
        $existing = $this->makeSuperblog($admin);
        $legacy = $admin->superblogs()->create([
            'template_id' => $existing->template_id,
            'name' => 'Legacy magazine',
            'slug' => '',
        ]);

        $this->actingAs($admin)->get(route('admin.superblogs.edit', $legacy))
            ->assertOk()
            ->assertSee('id="slug"', false);

        $this->put(route('admin.superblogs.update', $legacy), [
            'name' => $legacy->name,
            'slug' => 'legacy-magazine',
            'template_id' => $legacy->template_id,
        ])->assertRedirect(route('admin.superblogs.edit', $legacy));

        $this->assertDatabaseHas('superblogs', ['id' => $legacy->id, 'slug' => 'legacy-magazine']);
        $this->assertDatabaseHas('superblogs', ['id' => $existing->id, 'slug' => 'dagens-budbarare']);
    }

    public function test_users_without_access_cannot_open_or_save_the_builder(): void
    {
        $admin = $this->makeUser(approved: true, superAdmin: true);
        $staff = $this->makeUser(approved: true);
        $superblog = $this->makeSuperblog($admin);

        $this->actingAs($staff)->get(route('admin.superblogs.edit', $superblog))->assertForbidden();
        $this->put(route('admin.superblogs.update', $superblog), [
            'name' => 'Kapat',
            'slug' => 'dagens-budbarare',
            'template_id' => $superblog->template_id,
        ])->assertForbidden();

        $this->assertDatabaseHas('superblogs', ['id' => $superblog->id, 'name' => 'Dagens Budbärare']);
    }

    public function test_assigned_editor_gets_only_content_steps_and_cannot_save_settings(): void
    {
        $admin = $this->makeUser(approved: true, superAdmin: true);
        $editor = $this->makeUser(approved: true);
        $superblog = $this->makeSuperblog($admin);
        $superblog->staff()->attach($editor->getKey());

        $this->actingAs($editor)
            ->get(route('admin.superblogs.edit', $superblog))
            ->assertRedirect(route('admin.superblogs.edit', [$superblog, 'flik' => 'innehall']));

        $this->get(route('admin.superblogs.edit', [$superblog, 'flik' => 'innehall']))
            ->assertOk()
            ->assertSee('1 Innehåll')
            ->assertSee('2 Skriv artikel')
            ->assertSee('3 Publicera')
            ->assertDontSee('1 Grund')
            ->assertDontSee('2 Utseende')
            ->assertDontSee('3 Flöden');

        $this->get(route('admin.superblogs.edit', [$superblog, 'flik' => 'grund']))
            ->assertRedirect(route('admin.superblogs.edit', [$superblog, 'flik' => 'innehall']));

        $this->put(route('admin.superblogs.update', $superblog), [
            'name' => 'Changed by editor',
            'slug' => 'changed-by-editor',
            'template_id' => $superblog->template_id,
        ])->assertForbidden();

        $this->put(route('admin.superblogs.theme.update', $superblog), ['theme' => 'modern'])
            ->assertForbidden();

        $this->assertSame($superblog->name, $superblog->fresh()->name);
    }

    public function test_empty_magazine_hint_links_to_the_next_step_until_an_article_is_published(): void
    {
        $admin = $this->makeUser(approved: true, superAdmin: true);
        $superblog = $this->makeSuperblog($admin);
        $next = fn (string $label, string $tab): string => 'href="'.route('admin.superblogs.edit', [$superblog, 'flik' => $tab]).'" data-empty-magazine-next class="font-bold text-studio-brand-text studio-focus-ring">'.$label.' →</a>';

        // No feeds yet: add one.
        $this->actingAs($admin)->get(route('admin.superblogs.edit', $superblog))
            ->assertSee('Tomt magasin')
            ->assertSee($next('Lägg till flöde', 'floden'), false);

        // A feed without fetched items: fetch.
        $source = $superblog->rssSources()->create(['name' => 'Lokalnytt', 'url' => 'https://exempel.se/rss.xml', 'is_active' => true]);
        $this->get(route('admin.superblogs.edit', $superblog))
            ->assertSee($next('Hämta artiklar', 'floden'), false);

        // Fetched items but nothing published (a draft does not count): choose articles in Innehåll.
        foreach (range(1, 3) as $n) {
            $source->rssItems()->create(['title' => "Post $n", 'url' => "https://exempel.se/$n"]);
        }
        $superblog->articles()->create(['title' => 'Utkast', 'slug' => 'utkast', 'content' => 'Text', 'source_type' => 'manual']);
        $this->get(route('admin.superblogs.edit', $superblog))
            ->assertSee('Tomt magasin')
            ->assertSee($next('Välj artiklar att publicera', 'innehall'), false)
            ->assertDontSee('hämtade poster');

        $superblog->articles()->create(['title' => 'Klar', 'slug' => 'klar', 'content' => 'Text', 'source_type' => 'manual', 'status' => 'published', 'published_at' => now()]);

        $this->get(route('admin.superblogs.edit', $superblog))
            ->assertDontSee('data-empty-magazine-next', false);
    }
}
