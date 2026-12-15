<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * The legacy all-magazines flag no longer grants access (editors need explicit assignments), so it is dropped
 * without a review of its values (decided 8 December 2026). Rolling back restores the column as false for everyone.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table): void {
            $table->dropColumn('has_all_superblogs_access');
        });
    }

    public function down(): void
    {
        Schema::table('users', function (Blueprint $table): void {
            $table->boolean('has_all_superblogs_access')->default(false);
        });
    }
};
