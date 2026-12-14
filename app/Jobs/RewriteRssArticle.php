<?php

namespace App\Jobs;

use App\Exceptions\ArticleRewriteServiceUnavailableException;
use App\Models\Article;
use App\Services\ArticleRewriteService;
use App\Services\RssAutoPublisher;
use App\Services\WarningRecorder;
use App\Support\ArticleContentDocument;
use App\Support\ArticleWorkingFingerprint;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Throwable;

class RewriteRssArticle implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public const TIMEOUT_SECONDS = 75;

    public int $tries = 3;

    public array $backoff = [60, 300];

    public int $timeout = self::TIMEOUT_SECONDS;

    public function __construct(
        public readonly int $articleId,
        public readonly string $jobToken,
        public readonly string $expectedFingerprint,
    ) {}

    public function handle(ArticleRewriteService $rewriter, ArticleContentDocument $documents, ArticleWorkingFingerprint $fingerprints): void
    {
        $claimed = DB::transaction(function () use ($fingerprints): ?Article {
            $article = Article::query()->lockForUpdate()->find($this->articleId);
            if (! $article
                || $article->source_type !== 'rss'
                || $article->status === 'published'
                || $article->ai_job_token !== $this->jobToken) {
                return null;
            }

            if ($article->ai_status === 'processing') {
                $startedAt = $article->ai_processing_started_at;
                if ($this->attempts() <= 1 || ! $startedAt || $startedAt->gt(now()->subMinutes(2))) {
                    $this->release(60);

                    return null;
                }
            } elseif ($article->ai_status !== 'queued') {
                return null;
            }

            if ($fingerprints->for($article) !== $this->expectedFingerprint) {
                $article->forceFill([
                    'ai_status' => 'failed',
                    'ai_error' => 'Artikeln ändrades innan omskrivningen kunde sparas. Granska innehållet och försök igen.',
                    'ai_job_token' => null,
                    'ai_processing_started_at' => null,
                    'is_selected_for_publication' => false,
                ])->save();

                return null;
            }

            $article->forceFill([
                'ai_status' => 'processing',
                'ai_error' => null,
                'ai_attempts' => $this->attempts(),
                'ai_processing_started_at' => now(),
            ])->save();

            return $article->load('rssItem');
        });

        if (! $claimed || ! $claimed->rssItem) {
            if ($claimed) {
                $this->markFailed('RSS-källan saknas. Omskrivningen kunde inte genomföras.');
            }

            return;
        }

        try {
            $source = $claimed->rssItem->content ?: $claimed->rssItem->summary ?: '';
            $rewrite = $rewriter->rewrite($claimed->rssItem->title, $source);
            app(WarningRecorder::class)->aiServiceRecovered();
        } catch (Throwable $exception) {
            // Retry transient provider failures without exposing provider responses or source text to users/logs.
            Article::query()->whereKey($this->articleId)->where('ai_job_token', $this->jobToken)->update([
                'ai_status' => 'queued',
                'ai_processing_started_at' => null,
            ]);
            throw $exception;
        }

        DB::transaction(function () use ($rewrite, $documents, $fingerprints): void {
            $article = Article::query()->lockForUpdate()->find($this->articleId);
            if (! $article
                || $article->source_type !== 'rss'
                || $article->status === 'published'
                || $article->ai_job_token !== $this->jobToken
                || $article->ai_status !== 'processing') {
                return;
            }

            if ($fingerprints->for($article) !== $this->expectedFingerprint) {
                $article->forceFill([
                    'ai_status' => 'failed',
                    'ai_error' => 'Artikeln ändrades medan omskrivningen pågick. Dina ändringar har behållits.',
                    'ai_job_token' => null,
                    'ai_processing_started_at' => null,
                    'is_selected_for_publication' => false,
                ])->save();

                return;
            }

            $article->title = $rewrite['title'];
            $article->slug = $this->uniqueSlug($article, $rewrite['title']);
            $documents->storeOn($article, $rewrite['document']);
            $article->forceFill([
                'ai_status' => 'ready',
                'ai_error' => null,
                'ai_job_token' => null,
                'ai_processing_started_at' => null,
                'is_selected_for_publication' => true,
                'status' => 'draft',
                'image_search_query' => ($rewrite['image_keywords'] ?? '') !== '' ? $rewrite['image_keywords'] : null,
                'meta_title' => ($rewrite['meta_title'] ?? '') !== '' ? $rewrite['meta_title'] : null,
                'meta_description' => ($rewrite['meta_description'] ?? '') !== '' ? $rewrite['meta_description'] : null,
            ])->save();

            // The text is ready on its own; an illustration follows in a separate job when there is no image yet.
            if (! $article->image()->exists()) {
                GenerateArticleImage::queueFor($article, $fingerprints);
            }
        });

        // Only does something when the article already had an image; otherwise the image job publishes it.
        app(RssAutoPublisher::class)->publishIfReady($this->articleId);
    }

    public function failed(?Throwable $exception): void
    {
        if ($exception instanceof ArticleRewriteServiceUnavailableException) {
            // Raised before the article fails so it is covered by this one service-wide warning.
            app(WarningRecorder::class)->aiServiceUnavailable($exception->warningMessage);
            $this->markFailed('AI-tjänsten var inte tillgänglig (kvot eller API-nyckel). Försök igen när en admin har åtgärdat det.');

            return;
        }

        $this->markFailed('AI-omskrivningen kunde inte slutföras. Försök igen eller kontakta en admin.');
    }

    private function markFailed(string $message): void
    {
        // A model save (not a query update) so the Article observer records the warning.
        DB::transaction(function () use ($message): void {
            $article = Article::query()
                ->whereKey($this->articleId)
                ->where('ai_job_token', $this->jobToken)
                ->where('status', '!=', 'published')
                ->lockForUpdate()
                ->first();

            $article?->forceFill([
                'ai_status' => 'failed',
                'ai_error' => $message,
                'ai_job_token' => null,
                'ai_processing_started_at' => null,
                'is_selected_for_publication' => false,
            ])->save();
        });
    }

    private function uniqueSlug(Article $article, string $title): string
    {
        $base = Str::slug($title) ?: 'rss-article-'.$article->getKey();
        $base = rtrim(mb_substr($base, 0, 240), '-') ?: 'rss-article-'.$article->getKey();
        $slug = $base;
        $suffix = 2;

        while ($article->superblog->articles()->where('slug', $slug)->where('id', '<>', $article->getKey())->exists()) {
            $ending = '-'.$suffix++;
            $slug = rtrim(mb_substr($base, 0, 255 - strlen($ending)), '-').$ending;
        }

        return $slug;
    }
}
