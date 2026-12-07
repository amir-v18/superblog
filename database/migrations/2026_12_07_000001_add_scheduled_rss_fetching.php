<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Scheduled RSS fetching (decided 7 December 2026): a global interval in app_settings (off until an admin sets it),
 * a per-source daily cap for scheduled imports, and over-cap items saved as skipped so they never become a backlog.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('app_settings', function (Blueprint $table) {
            $table->id();
            $table->string('key')->unique();
            $table->text('value')->nullable();
            $table->timestamps();
        });

        Schema::table('rss_sources', function (Blueprint $table) {
            $table->unsignedSmallInteger('daily_limit')->default(5)->after('is_active');
            $table->timestamp('last_scheduled_fetch_at')->nullable()->after('last_fetched_at');
        });

        Schema::table('rss_items', function (Blueprint $table) {
            // manual or scheduled; null for items fetched before this migration.
            $table->string('fetched_via', 16)->nullable()->after('content_hash');
            $table->timestamp('skipped_at')->nullable()->after('fetched_via');
            $table->index(['rss_source_id', 'fetched_via', 'created_at']);
        });
    }

    public function down(): void
    {
        Schema::table('rss_items', function (Blueprint $table) {
            $table->dropIndex(['rss_source_id', 'fetched_via', 'created_at']);
            $table->dropColumn(['fetched_via', 'skipped_at']);
        });

        Schema::table('rss_sources', function (Blueprint $table) {
            $table->dropColumn(['daily_limit', 'last_scheduled_fetch_at']);
        });

        Schema::dropIfExists('app_settings');
    }
};
