<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('media', function (Blueprint $table) {
            $table->boolean('ai_generated')->default(false)->after('alt_text');
        });

        Schema::table('articles', function (Blueprint $table) {
            // queued / processing / failed while an automatic image is pending; null otherwise.
            $table->string('ai_image_status', 20)->nullable()->after('ai_processing_started_at');
            $table->text('ai_image_error')->nullable()->after('ai_image_status');
        });
    }

    public function down(): void
    {
        Schema::table('articles', function (Blueprint $table) {
            $table->dropColumn(['ai_image_status', 'ai_image_error']);
        });

        Schema::table('media', function (Blueprint $table) {
            $table->dropColumn('ai_generated');
        });
    }
};
