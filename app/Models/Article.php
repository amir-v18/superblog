<?php

namespace App\Models;

use App\Enums\ArticleContentFormat;
use App\Services\WarningRecorder;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

#[Fillable(['superblog_id', 'rss_item_id', 'title', 'meta_title', 'meta_description', 'author_name', 'slug', 'content', 'content_format', 'source_type', 'status', 'is_selected_for_publication', 'published_at'])]
class Article extends Model
{
    /** Search-engine lengths: Google shows about 60 title characters and 155 description characters. */
    public const META_TITLE_MAX = 70;

    public const META_DESCRIPTION_MAX = 160;

    /**
     * Om oss, Kontakt and Integritetspolicy are articles with a page key (App\Support\MagazinePages). This global
     * scope keeps them out of every ordinary article query: front pages, Innehåll, Publicera, the sitemap's article
     * list, counts and caps. Code that wants them asks with Superblog::magazinePages() or articlesAndPages().
     */
    public const PAGES_SCOPE = 'withoutMagazinePages';

    protected static function booted(): void
    {
        static::addGlobalScope(self::PAGES_SCOPE, fn (Builder $query) => $query->whereNull($query->qualifyColumn('page')));

        // Warnings tied to an article's state: a failed AI rewrite, and leftover customer text after backlink removal.
        static::updated(function (Article $article): void {
            $warnings = app(WarningRecorder::class);

            if ($article->wasChanged('ai_image_status')) {
                $article->ai_image_status === 'failed'
                    ? $warnings->aiImageFailed($article)
                    : $warnings->aiImageRecovered($article);
            }

            // Published, or no longer waiting to be: a skipped publication no longer needs fixing.
            if (($article->status === 'published' && $article->wasChanged(['status', 'published_snapshot']))
                || ($article->wasChanged('is_selected_for_publication') && ! $article->is_selected_for_publication)) {
                $warnings->publicationBlockedResolved($article);
            }

            if (! $article->wasChanged(['ai_status', 'status'])) {
                return;
            }

            // Republishing after the leftover text was handled closes the backlink warning.
            if ($article->wasChanged('status') && $article->status === 'published') {
                $warnings->backlinkCleanupResolved($article);
            }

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

    public const AI_IMAGE_PENDING = ['queued', 'processing'];

    /**
     * The AI state shown in Innehåll and used for publishing: a finished rewrite waits as 'image' while its
     * automatic illustration is still being made, so it cannot be published without it. A failed image does not wait.
     */
    public function aiPipelineStatus(): string
    {
        if ($this->ai_status === 'ready' && in_array($this->ai_image_status, self::AI_IMAGE_PENDING, true)) {
            return 'image';
        }

        return (string) $this->ai_status;
    }

    public function isAiReadyForPublication(): bool
    {
        return $this->source_type !== 'rss' || in_array($this->aiPipelineStatus(), ['not_required', 'ready'], true);
    }

    protected function casts(): array
    {
        return [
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
