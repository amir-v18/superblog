<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Scheduled RSS fetching and its daily cap become magazine settings, and RSS articles can publish themselves
 * (decided 9 December 2026). Existing magazines take over today's global interval and cap, so nothing changes
 * for them; the old app_settings rows are left in place and no longer read.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('superblogs', function (Blueprint $table): void {
            $table->unsignedSmallInteger('rss_fetch_interval_minutes')->nullable();
            $table->unsignedSmallInteger('rss_daily_limit')->default(5);
            $table->boolean('auto_publish_rss')->default(true);
        });

        if (! Schema::hasTable('app_settings')) {
            return;
        }

        $global = DB::table('app_settings')->pluck('value', 'key');
        $interval = $global['rss_fetch_interval_minutes'] ?? null;
        $limit = $global['rss_daily_limit'] ?? null;

        DB::table('superblogs')->update([
            'rss_fetch_interval_minutes' => is_numeric($interval) && (int) $interval >= 15 && (int) $interval <= 1440 ? (int) $interval : null,
            'rss_daily_limit' => is_numeric($limit) && (int) $limit >= 1 && (int) $limit <= 500 ? (int) $limit : 5,
        ]);
    }

    public function down(): void
    {
        Schema::table('superblogs', function (Blueprint $table): void {
            $table->dropColumn(['rss_fetch_interval_minutes', 'rss_daily_limit', 'auto_publish_rss']);
        });
    }
};
