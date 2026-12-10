<?php

namespace App\Jobs;

use App\Exceptions\ArticleImageException;
use App\Models\Article;
use App\Services\ArticleImageService;
use App\Services\RssAutoPublisher;
use App\Services\StockPhotoService;
use App\Support\ArticleContentDocument;
use App\Support\ArticleWorkingFingerprint;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Throwable;

/**
 * Adds an image to an RSS article after its rewrite: a royalty-free photo from Pexels or Pixabay when one is found
 * (decided 10 December 2026), otherwise an AI illustration. Never replaces an existing image, and skips the
 * article if anyone changed it after the job was queued, so editor work is never overwritten.
 */
class GenerateArticleImage implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable;

    public int $tries = 2;

    public array $backoff = [60];

    public int $timeout = RewriteRssArticle::TIMEOUT_SECONDS;

    public function __construct(
        public readonly int $articleId,
        public readonly string $expectedFingerprint,
    ) {}

    public static function queueFor(Article $article, ArticleWorkingFingerprint $fingerprints): void
    {
        $article->forceFill(['ai_image_status' => 'queued', 'ai_image_error' => null])->save();
        self::dispatch((int) $article->getKey(), $fingerprints->for($article))->afterCommit();
    }

    public function handle(ArticleImageService $images, ArticleContentDocument $documents, ArticleWorkingFingerprint $fingerprints, ?StockPhotoService $stockPhotos = null): void
    {
        $stockPhotos ??= app(StockPhotoService::class);

        $article = DB::transaction(function () use ($fingerprints): ?Article {
            $article = Article::query()->lockForUpdate()->find($this->articleId);
            if (! $article || ! in_array($article->ai_image_status, ['queued', 'processing'], true)) {
                return null;
            }

            if ($article->status === 'published' || $article->image()->exists()
                || $fingerprints->for($article) !== $this->expectedFingerprint) {
                $article->forceFill(['ai_image_status' => null, 'ai_image_error' => null])->save();

                return null;
            }

            $article->forceFill(['ai_image_status' => 'processing'])->save();

            return $article;
        });

        if (! $article) {
            return;
        }

        try {
            // The rewrite's English search words when there are any, otherwise the Swedish title.
            $query = (string) $article->image_search_query;
            $generated = $stockPhotos->find($query !== '' ? $query : $article->title, $query !== '' ? 'en' : 'sv', $article->title)
                ?? $images->generate($article->title, $images->introductionFor($article));
        } catch (Throwable $exception) {
            Article::query()->whereKey($this->articleId)->where('ai_image_status', 'processing')->update(['ai_image_status' => 'queued']);
            throw $exception;
        }

        $path = 'articles/'.$this->articleId.'/'.Str::uuid().'.'.$generated['extension'];
        if (! Storage::disk('article_media')->put($path, $generated['contents'])) {
            throw ArticleImageException::failed();
        }

        try {
            $stored = DB::transaction(function () use ($generated, $path, $documents, $fingerprints): bool {
                $article = Article::query()->lockForUpdate()->find($this->articleId);
                if (! $article || $article->ai_image_status !== 'processing') {
                    return false;
                }

                if ($article->status === 'published' || $article->image()->exists()
                    || $fingerprints->for($article) !== $this->expectedFingerprint) {
                    $article->forceFill(['ai_image_status' => null, 'ai_image_error' => null])->save();

                    return false;
                }

                $media = $article->image()->create([
                    'path' => $path,
                    'filename' => ($generated['source_name'] ? Str::lower($generated['source_name']).'-photo.' : 'ai-illustration.').$generated['extension'],
                    'mime_type' => $generated['mime_type'],
                    'alt_text' => $generated['alt_text'],
                    'ai_generated' => $generated['ai_generated'],
                    'source_name' => $generated['source_name'],
                    'source_url' => $generated['source_url'] ?: null,
                    'credit_name' => $generated['credit_name'],
                    'credit_url' => $generated['credit_url'] ?: null,
                ]);

                $document = $documents->readFrom($article);
                if ($document !== null) {
                    // Right after the introduction, where the public page shows the lead image.
                    array_splice($document['blocks'], 1, 0, [[
                        'id' => (string) Str::uuid(),
                        'type' => 'image',
                        'media_id' => (int) $media->getKey(),
                        'caption' => '',
                    ]]);
                    $documents->storeOn($article, $document);
                }

                $article->forceFill(['ai_image_status' => null, 'ai_image_error' => null])->save();

                return true;
            });
        } catch (Throwable $exception) {
            Storage::disk('article_media')->delete($path);
            throw $exception;
        }

        if (! $stored) {
            Storage::disk('article_media')->delete($path);

            return;
        }

        // An RSS article with its text and image ready publishes itself when the magazine allows it.
        app(RssAutoPublisher::class)->publishIfReady($this->articleId);
    }

    public function failed(?Throwable $exception): void
    {
        $message = $exception instanceof ArticleImageException
            ? $exception->getMessage()
            : ArticleImageException::failed()->getMessage();

        DB::transaction(function () use ($message): void {
            $article = Article::query()->lockForUpdate()->find($this->articleId);
            if (! $article || ! in_array($article->ai_image_status, ['queued', 'processing'], true)) {
                return;
            }

            // A model save so the Article observer records the warning.
            $article->forceFill(['ai_image_status' => 'failed', 'ai_image_error' => $message])->save();
        });
    }
}
