<?php

namespace Tests\Feature\Seeders;

use App\Models\Template;
use App\Models\User;
use Database\Seeders\TemplateSeeder;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use RuntimeException;
use Tests\TestCase;

class StableTemplateIdentityTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        // These tests run the November template-key migration, which predates the cleanup that dropped the
        // legacy template and Superblog slug columns, so those columns are put back first.
        (require database_path('migrations/2026_12_08_000004_drop_legacy_template_columns.php'))->down();
        (require database_path('migrations/2026_12_08_000003_replace_superblog_slug_with_unique_name.php'))->down();
    }

    public function test_migration_maps_templates_by_slug_when_database_ids_differ_and_preserves_relationships(): void
    {
        // Oliver's database uses ID 2 for Modern and ID 4 for Classic; IDs are not template identities.
        $this->insertLegacyTemplate(2, 'Modern magasin', 'modern', true);
        $this->insertLegacyTemplate(4, 'Klassisk tidning', 'classic', false);
        $user = User::factory()->create();
        $modernBlog = $user->superblogs()->create([
            'template_id' => 2,
            'name' => 'Modern Superblog',
            'slug' => 'modern-superblog',
        ]);
        $classicBlog = $user->superblogs()->create([
            'template_id' => 4,
            'name' => 'Classic Superblog',
            'slug' => 'classic-superblog',
        ]);

        $this->stableKeyMigration()->up();

        $this->assertDatabaseHas('templates', [
            'id' => 2,
            'name' => 'Modern magasin',
            'slug' => 'modern',
            'seed_key' => 'template-modern',
            'is_active' => true,
        ]);
        $this->assertDatabaseHas('templates', [
            'id' => 4,
            'name' => 'Klassisk tidning',
            'slug' => 'classic',
            'seed_key' => 'template-classic',
            'is_active' => false,
        ]);
        $this->assertSame(2, $modernBlog->fresh()->template_id);
        $this->assertSame(4, $classicBlog->fresh()->template_id);
    }

    public function test_migration_fails_without_partial_changes_when_a_required_template_is_missing(): void
    {
        $this->insertLegacyTemplate(2, 'Modern magasin', 'modern', true);

        try {
            $this->stableKeyMigration()->up();
            $this->fail('Expected the migration to reject a missing classic template.');
        } catch (RuntimeException $exception) {
            $this->assertStringContainsString("template slug 'classic' is missing", $exception->getMessage());
        }

        $this->assertNull(Template::findOrFail(2)->seed_key);
    }

    public function test_migration_rejects_duplicate_template_slugs_before_updating_any_key(): void
    {
        // The production schema has a unique slug index; remove it here to simulate a corrupted legacy table.
        Schema::table('templates', fn (Blueprint $table) => $table->dropUnique(['slug']));
        $this->insertLegacyTemplate(2, 'Modern magasin', 'modern', true);
        $this->insertLegacyTemplate(4, 'Klassisk tidning', 'classic', true);
        $this->insertLegacyTemplate(5, 'Duplicate Modern', 'modern', true);

        try {
            $this->stableKeyMigration()->up();
            $this->fail('Expected the migration to reject an ambiguous modern slug.');
        } catch (RuntimeException $exception) {
            $this->assertStringContainsString("template slug 'modern' is ambiguous", $exception->getMessage());
        }

        $this->assertNull(Template::findOrFail(2)->seed_key);
        $this->assertNull(Template::findOrFail(4)->seed_key);
        $this->assertNull(Template::findOrFail(5)->seed_key);
    }

    public function test_migration_rejects_a_template_with_an_unexpected_existing_key(): void
    {
        $this->insertLegacyTemplate(2, 'Modern magasin', 'modern', true, 'template-classic');
        $this->insertLegacyTemplate(4, 'Klassisk tidning', 'classic', true);

        try {
            $this->stableKeyMigration()->up();
            $this->fail('Expected the migration to reject the unexpected key on Modern.');
        } catch (RuntimeException $exception) {
            $this->assertStringContainsString("template slug 'modern' already has unexpected key 'template-classic'", $exception->getMessage());
        }

        $this->assertSame('template-classic', Template::findOrFail(2)->seed_key);
        $this->assertNull(Template::findOrFail(4)->seed_key);
    }

    public function test_migration_rejects_a_stable_key_already_assigned_to_another_slug(): void
    {
        $this->insertLegacyTemplate(2, 'Modern magasin', 'modern', true);
        $this->insertLegacyTemplate(4, 'Klassisk tidning', 'classic', true);
        $this->insertLegacyTemplate(8, 'Legacy template', 'legacy', false, 'template-modern');

        try {
            $this->stableKeyMigration()->up();
            $this->fail('Expected the migration to reject a key assigned to a different slug.');
        } catch (RuntimeException $exception) {
            $this->assertStringContainsString("the key already belongs to template slug 'legacy'", $exception->getMessage());
        }

        $this->assertNull(Template::findOrFail(2)->seed_key);
        $this->assertNull(Template::findOrFail(4)->seed_key);
        $this->assertSame('template-modern', Template::findOrFail(8)->seed_key);
    }

    public function test_migration_rejects_duplicate_existing_stable_keys_before_updating_any_key(): void
    {
        // The production schema makes seed_key unique; remove the index to simulate a corrupted legacy table.
        Schema::table('templates', fn (Blueprint $table) => $table->dropUnique(['seed_key']));
        $this->insertLegacyTemplate(2, 'Modern magasin', 'modern', true);
        $this->insertLegacyTemplate(4, 'Klassisk tidning', 'classic', true);
        $this->insertLegacyTemplate(6, 'Legacy one', 'legacy-one', false, 'unexpected-key');
        $this->insertLegacyTemplate(7, 'Legacy two', 'legacy-two', false, 'unexpected-key');

        try {
            $this->stableKeyMigration()->up();
            $this->fail('Expected the migration to reject duplicate existing stable keys.');
        } catch (RuntimeException $exception) {
            $this->assertStringContainsString('Duplicate existing keys: unexpected-key', $exception->getMessage());
        }

        $this->assertNull(Template::findOrFail(2)->seed_key);
        $this->assertNull(Template::findOrFail(4)->seed_key);
    }

    public function test_migration_rejects_unmapped_unkeyed_templates_without_partial_updates(): void
    {
        $this->insertLegacyTemplate(2, 'Modern magasin', 'modern', true);
        $this->insertLegacyTemplate(4, 'Klassisk tidning', 'classic', true);
        $this->insertLegacyTemplate(5, 'Unknown legacy template', 'unknown', false);

        try {
            $this->stableKeyMigration()->up();
            $this->fail('Expected the migration to reject an unmapped legacy template.');
        } catch (RuntimeException $exception) {
            $this->assertStringContainsString('unknown (ID 5)', $exception->getMessage());
        }

        $this->assertNull(Template::findOrFail(2)->seed_key);
        $this->assertNull(Template::findOrFail(4)->seed_key);
        $this->assertNull(Template::findOrFail(5)->seed_key);
    }

    public function test_seeder_refuses_to_duplicate_or_guess_an_unkeyed_existing_template(): void
    {
        $template = Template::create([
            'name' => 'Renamed Modern',
            'slug' => 'a-different-slug',
            'layout' => 'layouts.public',
            'is_active' => false,
        ]);

        try {
            app(TemplateSeeder::class)->run();
            $this->fail('Expected the seeder to stop when a template has no stable key.');
        } catch (RuntimeException $exception) {
            $this->assertStringContainsString('Unmapped template IDs: '.$template->id, $exception->getMessage());
        }

        $this->assertDatabaseCount('templates', 1);
        $this->assertNull($template->fresh()->seed_key);
    }

    public function test_fresh_template_seeding_uses_stable_keys_and_is_idempotent(): void
    {
        app(TemplateSeeder::class)->run();
        app(TemplateSeeder::class)->run();

        $this->assertDatabaseCount('templates', count(config('templates.list')));
        $this->assertDatabaseHas('templates', ['seed_key' => 'template-modern']);
        $this->assertDatabaseHas('templates', ['seed_key' => 'template-classic']);
        $this->assertDatabaseHas('templates', ['seed_key' => 'template-rutor', 'name' => 'Rutor', 'is_active' => true]);
        $this->assertDatabaseHas('templates', ['seed_key' => 'template-aventyr', 'name' => 'Äventyr', 'is_active' => true]);
        $this->assertDatabaseHas('templates', ['seed_key' => 'template-inredning', 'name' => 'Inredning', 'is_active' => true]);
    }

    private function insertLegacyTemplate(int $id, string $name, string $slug, bool $active, ?string $seedKey = null): void
    {
        DB::table('templates')->insert([
            'id' => $id,
            'name' => $name,
            'slug' => $slug,
            'seed_key' => $seedKey,
            'layout' => 'layouts.public',
            'is_active' => $active,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }

    private function stableKeyMigration(): object
    {
        return require database_path('migrations/2026_11_16_000001_assign_stable_template_keys.php');
    }
}
