<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('rss_sources', function (Blueprint $table) {
            // The last time the whole feed was read (a 200 answer). A scheduled fetch asks "has it changed?" only
            // within a day of it, so a server that wrongly answers 304 is still read at least once a day.
            $table->timestamp('last_full_fetch_at')->nullable()->after('last_modified');
        });
    }

    public function down(): void
    {
        Schema::table('rss_sources', function (Blueprint $table) {
            $table->dropColumn('last_full_fetch_at');
        });
    }
};
