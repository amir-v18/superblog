<?php

namespace App\Models;

use App\Enums\ArticleContentFormat;
use App\Services\WarningRecorder;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

#[Fillable(['superblog_id', 'rss_item_id', 'title', 'author_name', 'slug', 'content', 'content_format', 'source_type', 'status', 'is_locked', 'is_selected_for_publication', 'published_at'])]
class Article extends Model
{
    protected static function booted(): void
    {
        // A failed AI rewrite raises a warning; it clears once the article is rewritten or published.
        static::updated(function (Article $article): void {
            if (! $article->wasChanged(['ai_status', 'status'])) {
                return;
            }

            $warnings = app(WarningRecorder::class);

            if ($article->ai_status === 'failed' && $article->status !== 'published') {
                if ($article->wasChanged('ai_status')) {
                    $warnings->aiRewriteFailed($article);
                }

                return;
            }

            if ($article->status === 'published' || ! in_array($article->ai_status, ['queued', 'processing'], true)) {
                $warnings->aiRewriteRecovered($article);
            }
        });
    }

    protected function casts(): array
    {
        return [
            'is_locked' => 'boolean',
            'is_selected_for_publication' => 'boolean',
            'published_at' => 'datetime',
            'content_modified_at' => 'datetime',
            'content_format' => ArticleContentFormat::class,
            'published_snapshot' => 'array',
            'ai_attempts' => 'integer',
            'ai_processing_started_at' => 'datetime',
        ];
    }

    public function superblog(): BelongsTo
    {
        return $this->belongsTo(Superblog::class);
    }

    public function rssItem(): BelongsTo
    {
        return $this->belongsTo(RssItem::class);
    }

    public function articleLinks(): HasMany
    {
        return $this->hasMany(ArticleLink::class);
    }

    public function media(): HasOne
    {
        return $this->hasOne(Media::class);
    }

    public function image(): HasOne
    {
        return $this->hasOne(Media::class);
    }
}
