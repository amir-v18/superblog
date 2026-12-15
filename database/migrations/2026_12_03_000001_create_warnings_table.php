<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('warnings', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('superblog_id')->constrained()->cascadeOnDelete();
            $table->string('type', 40);
            $table->string('severity', 20);
            $table->foreignId('rss_source_id')->nullable()->constrained()->cascadeOnDelete();
            $table->foreignId('article_id')->nullable()->constrained()->cascadeOnDelete();
            $table->string('message', 500);
            $table->unsignedInteger('occurrences')->default(1);
            $table->timestamp('last_occurred_at');
            $table->foreignId('reported_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('reported_at')->nullable();
            $table->timestamp('resolved_at')->nullable();
            $table->foreignId('resolved_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->index(['resolved_at', 'superblog_id']);
            $table->index(['type', 'rss_source_id', 'article_id', 'resolved_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('warnings');
    }
};
