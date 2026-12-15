<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable(['article_id', 'path', 'filename', 'mime_type', 'alt_text', 'ai_generated', 'source_name', 'source_url', 'credit_name', 'credit_url'])]
class Media extends Model
{
    /** Royalty-free photo services an image may come from; their photos carry a credit line. */
    public const PHOTO_SOURCES = ['Pexels', 'Pixabay'];

    /** The photo's credit fields, empty for uploads and AI images. */
    public const CREDIT_FIELDS = ['source_name', 'source_url', 'credit_name', 'credit_url'];

    protected static function booted(): void
    {
        // Any image on the article settles a pending or failed automatic illustration (the job then skips the
        // article) and closes its warning.
        static::saved(function (Media $media): void {
            Article::query()->whereKey($media->article_id)->whereIn('ai_image_status', ['queued', 'processing', 'failed'])->first()
                ?->forceFill(['ai_image_status' => null, 'ai_image_error' => null])->save();
        });
    }

    protected function casts(): array
    {
        return ['ai_generated' => 'boolean'];
    }

    public function article(): BelongsTo
    {
        return $this->belongsTo(Article::class);
    }
}
