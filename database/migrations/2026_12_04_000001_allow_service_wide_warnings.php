<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /** Service-wide warnings (such as the AI provider refusing every request) belong to no magazine. */
    public function up(): void
    {
        Schema::table('warnings', function (Blueprint $table): void {
            $table->foreignId('superblog_id')->nullable()->change();
        });
    }

    public function down(): void
    {
        Schema::table('warnings', function (Blueprint $table): void {
            $table->foreignId('superblog_id')->nullable(false)->change();
        });
    }
};
