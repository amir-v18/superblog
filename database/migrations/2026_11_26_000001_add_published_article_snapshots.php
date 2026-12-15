<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasColumn('articles', 'published_slug')) {
            Schema::table('articles', function (Blueprint $table): void {
                $table->string('published_slug')->nullable()->after('slug');
                $table->longText('published_snapshot')->nullable()->after('content_format');
                $table->unique(['superblog_id', 'published_slug'], 'articles_superblog_published_slug_unique');
            });
        }

        // Backfill only content that was publicly eligible before this migration.
        // Existing working values are copied as-is so current live pages keep their rendering.
        DB::table('articles')
            ->where('status', 'published')
            ->where('is_selected_for_publication', true)
            ->whereNotNull('published_at')
            ->whereNull('published_snapshot')
            ->orderBy('id')
            ->chunkById(100, function ($articles): void {
                foreach ($articles as $article) {
                    $links = DB::table('article_links')
                        ->where('article_id', $article->id)
                        ->orderBy('id')
                        ->get(['type', 'url', 'anchor_text'])
                        ->map(fn (object $link): array => [
                            'type' => $link->type,
                            'url' => $link->url,
                            'anchor_text' => $link->anchor_text,
                        ])->all();

                    $media = DB::table('media')->where('article_id', $article->id)->first();
                    $image = $media ? [
                        'id' => (int) $media->id,
                        'path' => $media->path,
                        'filename' => $media->filename,
                        'mime_type' => $media->mime_type,
                        'alt_text' => $media->alt_text,
                    ] : null;

                    $rssItem = $article->rss_item_id
                        ? DB::table('rss_items')->where('id', $article->rss_item_id)->first(['title', 'url', 'author'])
                        : null;
                    $sources = $rssItem ? [['name' => $rssItem->title, 'url' => $rssItem->url]] : [];

                    DB::table('articles')->where('id', $article->id)->update([
                        'published_slug' => $article->slug,
                        'published_snapshot' => json_encode([
                            'version' => 1,
                            'title' => $article->title,
                            'author_name' => $article->author_name,
                            'content' => $article->content,
                            'content_format' => $article->content_format,
                            'source_type' => $article->source_type,
                            'is_locked' => (bool) $article->is_locked,
                            'article_links' => $links,
                            'image' => $image,
                            'sources' => $sources,
                            'rss_author' => $rssItem?->author,
                        ], JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE),
                    ]);
                }
            });
    }

    public function down(): void
    {
        if (Schema::hasColumn('articles', 'published_snapshot')
            && DB::table('articles')->whereNotNull('published_snapshot')->exists()) {
            throw new RuntimeException('Cannot remove published article snapshots while snapshot data exists.');
        }

        Schema::table('articles', function (Blueprint $table): void {
            $table->dropUnique('articles_superblog_published_slug_unique');
            $table->dropColumn(['published_slug', 'published_snapshot']);
        });
    }
};
