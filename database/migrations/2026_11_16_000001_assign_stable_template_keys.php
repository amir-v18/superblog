<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    /** Assign stable keys to the existing catalog rows by their unique legacy slugs. */
    public function up(): void
    {
        DB::transaction(function (): void {
            $templates = DB::table('templates')
                ->orderBy('id')
                ->lockForUpdate()
                ->get(['id', 'slug', 'seed_key']);

            // A fresh database has no legacy rows; TemplateSeeder will create them with keys.
            if ($templates->isEmpty()) {
                return;
            }

            $mapping = [
                'modern' => 'template-modern',
                'classic' => 'template-classic',
            ];
            $targets = [];

            foreach ($mapping as $slug => $seedKey) {
                $matches = $templates->where('slug', $slug);

                if ($matches->count() !== 1) {
                    $reason = $matches->isEmpty() ? 'missing' : 'ambiguous (duplicate slug)';
                    throw new RuntimeException("Cannot safely assign {$seedKey}: template slug '{$slug}' is {$reason}.");
                }

                $targets[$slug] = $matches->first();
            }

            $duplicateKeys = $templates
                ->whereNotNull('seed_key')
                ->groupBy('seed_key')
                ->filter(fn ($rows): bool => $rows->count() > 1)
                ->keys();

            if ($duplicateKeys->isNotEmpty()) {
                throw new RuntimeException('Cannot safely assign stable template keys. Duplicate existing keys: '.$duplicateKeys->implode(', '));
            }

            foreach ($mapping as $slug => $seedKey) {
                $template = $targets[$slug];
                if ($template->seed_key !== null && $template->seed_key !== $seedKey) {
                    throw new RuntimeException("Cannot safely assign {$seedKey}: template slug '{$slug}' already has unexpected key '{$template->seed_key}'.");
                }

                $keyOwner = $templates->firstWhere('seed_key', $seedKey);

                if ($keyOwner !== null && (int) $keyOwner->id !== (int) $template->id) {
                    throw new RuntimeException("Cannot safely assign {$seedKey}: the key already belongs to template slug '{$keyOwner->slug}' (ID {$keyOwner->id}).");
                }
            }

            $unmappedIds = $templates
                ->whereNull('seed_key')
                ->reject(fn (object $template): bool => array_key_exists($template->slug, $mapping))
                ->map(fn (object $template): string => "{$template->slug} (ID {$template->id})")
                ->implode(', ');

            if ($unmappedIds !== '') {
                throw new RuntimeException('Cannot safely assign stable template keys. Unmapped existing templates: '.$unmappedIds);
            }

            foreach ($mapping as $slug => $seedKey) {
                DB::table('templates')
                    ->where('slug', $slug)
                    ->whereNull('seed_key')
                    ->update(['seed_key' => $seedKey]);
            }
        });
    }

    public function down(): void
    {
        // Keep the assigned stable identities on rollback; removing identity data could make a later
        // deployment seed duplicate templates or render existing Superblogs unpredictably.
    }
};
