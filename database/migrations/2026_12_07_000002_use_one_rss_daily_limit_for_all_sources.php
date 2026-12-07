<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * The daily cap for scheduled RSS imports is one admin setting for all sources (app_settings.rss_daily_limit,
 * decided 7 December 2026), so the per-source column is no longer used.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('rss_sources', function (Blueprint $table) {
            $table->dropColumn('daily_limit');
        });
    }

    public function down(): void
    {
        Schema::table('rss_sources', function (Blueprint $table) {
            $table->unsignedSmallInteger('daily_limit')->default(5)->after('is_active');
        });
    }
};
