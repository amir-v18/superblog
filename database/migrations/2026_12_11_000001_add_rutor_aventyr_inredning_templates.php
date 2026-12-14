<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Adds Rutor, Äventyr and Inredning to databases that already have templates, so a deploy needs no
 * extra seeding step. The rows are written out here instead of read from config/templates.php, so a
 * later change to the registry cannot change what this migration does.
 */
return new class extends Migration
{
    private const TEMPLATES = [
        'template-rutor' => 'Rutor',
        'template-aventyr' => 'Äventyr',
        'template-inredning' => 'Inredning',
    ];

    public function up(): void
    {
        DB::transaction(function (): void {
            // A fresh database has no template rows; TemplateSeeder creates the whole catalog there.
            if (! DB::table('templates')->lockForUpdate()->exists()) {
                return;
            }

            foreach (self::TEMPLATES as $seedKey => $name) {
                // Only missing rows are created, so a row someone already seeded keeps its name and active state.
                if (DB::table('templates')->where('seed_key', $seedKey)->exists()) {
                    continue;
                }

                DB::table('templates')->insert([
                    'seed_key' => $seedKey,
                    'name' => $name,
                    'is_active' => true,
                    'created_at' => now(),
                    'updated_at' => now(),
                ]);
            }
        });
    }

    public function down(): void
    {
        // Deliberately empty. Magazines may already use these templates, and the foreign key on
        // superblogs.template_id blocks deleting them. Deactivate them in admin instead.
    }
};
