<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('articles', function (Blueprint $table): void {
            $table->string('ai_status', 20)->default('not_required')->after('source_type');
            $table->text('ai_error')->nullable()->after('ai_status');
            $table->unsignedInteger('ai_attempts')->default(0)->after('ai_error');
            $table->uuid('ai_job_token')->nullable()->after('ai_attempts');
            $table->timestamp('ai_processing_started_at')->nullable()->after('ai_job_token');
            $table->index(['source_type', 'ai_status'], 'articles_source_ai_status_index');
        });
    }

    public function down(): void
    {
        Schema::table('articles', function (Blueprint $table): void {
            $table->dropIndex('articles_source_ai_status_index');
            $table->dropColumn(['ai_status', 'ai_error', 'ai_attempts', 'ai_job_token', 'ai_processing_started_at']);
        });
    }
};
