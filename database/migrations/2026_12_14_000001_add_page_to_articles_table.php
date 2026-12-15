<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Om oss, Kontakt and Integritetspolicy are stored as articles (decided 14 December 2026), so they use the article
 * editor and publication. page names which one ('om-oss', 'kontakt', 'integritetspolicy'); it is null for every
 * ordinary article, so existing rows are untouched. A magazine has at most one row per page.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('articles', function (Blueprint $table): void {
            $table->string('page', 32)->nullable()->after('source_type');
            $table->unique(['superblog_id', 'page'], 'articles_superblog_page_unique');
        });
    }

    public function down(): void
    {
        Schema::table('articles', function (Blueprint $table): void {
            $table->dropUnique('articles_superblog_page_unique');
            $table->dropColumn('page');
        });
    }
};
