<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable(['article_id', 'path', 'filename', 'mime_type', 'alt_text', 'ai_generated'])]
class Media extends Model
{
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
