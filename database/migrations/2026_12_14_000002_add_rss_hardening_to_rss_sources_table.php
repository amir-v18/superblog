<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('rss_sources', function (Blueprint $table) {
            // The feed's own cache validators from the last full response, sent back on scheduled fetches.
            $table->string('etag')->nullable()->after('last_scheduled_fetch_at');
            $table->string('last_modified', 64)->nullable()->after('etag');
            // Failed fetches in a row; at RssSource::PAUSE_AFTER_FAILURES the feed is paused (paused_at set).
            $table->unsignedSmallInteger('consecutive_failures')->default(0)->after('last_modified');
            $table->timestamp('paused_at')->nullable()->after('consecutive_failures');
        });
    }

    public function down(): void
    {
        Schema::table('rss_sources', function (Blueprint $table) {
            $table->dropColumn(['etag', 'last_modified', 'consecutive_failures', 'paused_at']);
        });
    }
};
