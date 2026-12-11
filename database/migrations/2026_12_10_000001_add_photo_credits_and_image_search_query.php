<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Royalty-free photos from Pexels or Pixabay come before an AI illustration (decided 10 December 2026). A found
 * photo keeps its photographer and source for the credit line; the AI rewrite stores English search words for it.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('media', function (Blueprint $table): void {
            $table->string('source_name', 20)->nullable();
            $table->string('source_url', 2048)->nullable();
            $table->string('credit_name')->nullable();
            $table->string('credit_url', 2048)->nullable();
        });

        Schema::table('articles', function (Blueprint $table): void {
            $table->string('image_search_query')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('media', function (Blueprint $table): void {
            $table->dropColumn(['source_name', 'source_url', 'credit_name', 'credit_url']);
        });

        Schema::table('articles', function (Blueprint $table): void {
            $table->dropColumn('image_search_query');
        });
    }
};
