<?php

namespace Tests\Feature\Seeders;

use App\Models\Template;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class NewTemplatesMigrationTest extends TestCase
{
    use RefreshDatabase;

    private function migrate(): void
    {
        (require database_path('migrations/2026_12_11_000001_add_rutor_aventyr_inredning_templates.php'))->up();
    }

    public function test_it_does_nothing_on_a_database_without_templates(): void
    {
        $this->migrate();

        $this->assertDatabaseCount('templates', 0);
    }

    public function test_it_adds_the_missing_templates_and_keeps_existing_rows_unchanged(): void
    {
        Template::unguarded(fn () => Template::create(['seed_key' => 'template-modern', 'name' => 'Modern magasin', 'is_active' => true]));
        Template::unguarded(fn () => Template::create(['seed_key' => 'template-rutor', 'name' => 'Omdöpt', 'is_active' => false]));

        $this->migrate();
        $this->migrate();

        $this->assertDatabaseCount('templates', 4);
        $this->assertDatabaseHas('templates', ['seed_key' => 'template-rutor', 'name' => 'Omdöpt', 'is_active' => false]);
        $this->assertDatabaseHas('templates', ['seed_key' => 'template-aventyr', 'name' => 'Äventyr', 'is_active' => true]);
        $this->assertDatabaseHas('templates', ['seed_key' => 'template-inredning', 'name' => 'Inredning', 'is_active' => true]);
    }
}
