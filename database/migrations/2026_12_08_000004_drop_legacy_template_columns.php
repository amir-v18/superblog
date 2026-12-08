<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Templates are identified by seed_key, and their site views, theme and description live in config/templates.php,
 * so the old slug, description, layout and settings columns are no longer read.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('templates', function (Blueprint $table): void {
            $table->dropUnique('templates_slug_unique');
        });

        Schema::table('templates', function (Blueprint $table): void {
            $table->dropColumn(['slug', 'description', 'layout', 'settings']);
        });
    }

    public function down(): void
    {
        Schema::table('templates', function (Blueprint $table): void {
            $table->string('slug')->nullable();
            $table->text('description')->nullable();
            $table->string('layout')->default('layouts.public');
            $table->json('settings')->nullable();
        });

        // The old values are gone; the slug is restored from the seed key, or the ID for an unkeyed row.
        foreach (DB::table('templates')->orderBy('id')->get(['id', 'seed_key']) as $template) {
            DB::table('templates')->where('id', $template->id)->update(['slug' => $template->seed_key ?? 'template-'.$template->id]);
        }

        Schema::table('templates', function (Blueprint $table): void {
            $table->unique('slug');
        });
    }
};
