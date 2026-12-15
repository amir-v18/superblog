<?php

namespace App\Support;

use App\Enums\ArticleContentFormat;
use App\Models\Article;
use App\Models\Media;
use App\Models\Superblog;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Throwable;

/**
 * Copies an article's saved working version into a new manual draft in the same magazine (decided 4 December 2026).
 *
 * Copied: title (with " (kopia)"), search-engine title and description, body, byline, image (as its own file), and the customer links. Not copied: the
 * publication state, dates and live snapshot, and any RSS tie: a copy of an RSS article is a manual article without
 * its RSS source, so the source item still has exactly one article.
 */
class ArticleDuplicator
{
    private const SUFFIX = ' (kopia)';

    public function __construct(private readonly ArticleContentDocument $documents) {}

    public function duplicate(Article $source): Article
    {
        $source->loadMissing(['articleLinks', 'image']);
        $sourceImage = $source->image;
        $newImagePath = null;

        try {
            return DB::transaction(function () use ($source, $sourceImage, &$newImagePath): Article {
                // Lock the magazine like other article creation, so concurrent copies get unique slugs.
                $superblog = Superblog::query()->lockForUpdate()->findOrFail($source->superblog_id);
                $title = rtrim(mb_substr($source->title, 0, 255 - mb_strlen(self::SUFFIX))).self::SUFFIX;

                $copy = $superblog->articles()->create([
                    'title' => $title,
                    'author_name' => $source->author_name,
                    'meta_title' => $source->meta_title,
                    'meta_description' => $source->meta_description,
                    'slug' => ArticleSlug::forTitle($superblog, $title, fallback: 'artikel-kopia'),
                    'content' => $source->content,
                    'content_format' => $source->content_format,
                    'source_type' => 'manual',
                    'status' => 'draft',
                    'is_selected_for_publication' => false,
                ]);

                foreach ($source->articleLinks as $link) {
                    $copy->articleLinks()->create($link->only(['type', 'url', 'anchor_text']));
                }

                if ($sourceImage && Storage::disk('article_media')->exists($sourceImage->path)) {
                    $extension = pathinfo($sourceImage->path, PATHINFO_EXTENSION);
                    $newImagePath = 'articles/'.$copy->getKey().'/'.Str::uuid().($extension !== '' ? '.'.$extension : '');
                    Storage::disk('article_media')->copy($sourceImage->path, $newImagePath);

                    $image = $copy->image()->create([
                        'path' => $newImagePath,
                        'filename' => $sourceImage->filename,
                        'mime_type' => $sourceImage->mime_type,
                        'alt_text' => $sourceImage->alt_text,
                        'ai_generated' => $sourceImage->ai_generated,
                        ...$sourceImage->only(Media::CREDIT_FIELDS),
                    ]);

                    $this->pointImageBlockAt($copy, (int) $sourceImage->getKey(), (int) $image->getKey());
                } else {
                    $this->pointImageBlockAt($copy, (int) $sourceImage?->getKey(), null);
                }

                return $copy;
            });
        } catch (Throwable $exception) {
            if ($newImagePath !== null) {
                Storage::disk('article_media')->delete($newImagePath);
            }

            throw $exception;
        }
    }

    /** The body's image block references the article's own Media row, so it must follow the copied image. */
    private function pointImageBlockAt(Article $copy, int $oldMediaId, ?int $newMediaId): void
    {
        if ($copy->content_format !== ArticleContentFormat::BlocksV1) {
            return;
        }

        $document = $this->documents->deserialize($copy->content);
        $changed = false;
        $blocks = [];

        foreach ($document['blocks'] as $block) {
            if ($block['type'] === 'image') {
                $changed = true;
                if ($newMediaId === null || (int) $block['media_id'] !== $oldMediaId) {
                    continue;
                }
                $block['media_id'] = $newMediaId;
            }
            $blocks[] = $block;
        }

        if ($changed) {
            $this->documents->storeOn($copy, ['version' => $document['version'], 'blocks' => $blocks]);
            $copy->save();
        }
    }
}
