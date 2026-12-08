<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Paywalls are not planned (decided 8 December 2026), so the never-used lock flag goes. Older published snapshots
 * may still hold an is_locked key; nothing reads it.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('articles', function (Blueprint $table): void {
            $table->dropColumn('is_locked');
        });
    }

    public function down(): void
    {
        Schema::table('articles', function (Blueprint $table): void {
            $table->boolean('is_locked')->default(false);
        });
    }
};
