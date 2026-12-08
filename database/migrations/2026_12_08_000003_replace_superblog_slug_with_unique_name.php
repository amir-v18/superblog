<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

/**
 * Magazines are routed by domain, so the slug is no longer used. Its unique index was what kept names unique;
 * a unique index on name takes over (decided 8 December 2026). MySQL compares names without regard to letter
 * case, so the duplicate check here does the same and refuses to run if two names would clash.
 */
return new class extends Migration
{
    public function up(): void
    {
        $duplicateNames = DB::table('superblogs')
            ->selectRaw('LOWER(name) AS lower_name')
            ->groupByRaw('LOWER(name)')
            ->havingRaw('COUNT(*) > 1')
            ->pluck('lower_name');

        if ($duplicateNames->isNotEmpty()) {
            throw new RuntimeException('Cannot require unique magazine names while duplicates exist: '.$duplicateNames->implode(', '));
        }

        Schema::table('superblogs', function (Blueprint $table): void {
            $table->dropUnique('superblogs_slug_unique');
        });

        Schema::table('superblogs', function (Blueprint $table): void {
            $table->dropColumn('slug');
            $table->unique('name');
        });
    }

    public function down(): void
    {
        Schema::table('superblogs', function (Blueprint $table): void {
            $table->dropUnique('superblogs_name_unique');
            $table->string('slug')->nullable();
        });

        // Restored from the name as before; a name that makes the same slug as another gets its ID added.
        foreach (DB::table('superblogs')->orderBy('id')->get(['id', 'name']) as $superblog) {
            $slug = Str::slug($superblog->name) ?: 'magasin';
            if (DB::table('superblogs')->where('slug', $slug)->exists()) {
                $slug .= '-'.$superblog->id;
            }
            DB::table('superblogs')->where('id', $superblog->id)->update(['slug' => $slug]);
        }

        Schema::table('superblogs', function (Blueprint $table): void {
            $table->unique('slug');
        });
    }
};
