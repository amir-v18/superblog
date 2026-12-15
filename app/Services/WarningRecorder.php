<?php

namespace App\Services;

use App\Models\Article;
use App\Models\RssSource;
use App\Models\Warning;
use Illuminate\Support\Str;

class WarningRecorder
{
    public function rssFetchFailed(RssSource $rssSource, string $message): void
    {
        $this->raise(Warning::TYPE_RSS_FETCH_FAILED, Warning::SEVERITY_ERROR, $rssSource->superblog_id, $message, rssSourceId: $rssSource->getKey());
    }

    public function rssFetchSucceeded(RssSource $rssSource): void
    {
        $this->resolve(Warning::TYPE_RSS_FETCH_FAILED, rssSourceId: $rssSource->getKey());
    }

    public function aiRewriteFailed(Article $article): void
    {
        // While the AI service itself is blocked, that one warning stands for every article it fails.
        if ($this->openQuery(Warning::TYPE_AI_SERVICE_UNAVAILABLE, null, null)->exists()) {
            return;
        }

        $message = $article->ai_error ?: 'AI-omskrivningen kunde inte slutföras.';

        $this->raise(Warning::TYPE_AI_REWRITE_FAILED, Warning::SEVERITY_WARNING, $article->superblog_id, $message, articleId: $article->getKey());
    }

    public function aiRewriteRecovered(Article $article): void
    {
        $this->resolve(Warning::TYPE_AI_REWRITE_FAILED, articleId: $article->getKey());
    }

    public function aiImageFailed(Article $article): void
    {
        if ($this->openQuery(Warning::TYPE_AI_SERVICE_UNAVAILABLE, null, null)->exists()) {
            return;
        }

        $message = 'Artikeln publiceras utan bild om ingen läggs till. '.($article->ai_image_error ?: 'Bilden kunde inte genereras.');

        $this->raise(Warning::TYPE_AI_IMAGE_FAILED, Warning::SEVERITY_WARNING, $article->superblog_id, $message, articleId: $article->getKey());
    }

    public function aiImageRecovered(Article $article): void
    {
        $this->resolve(Warning::TYPE_AI_IMAGE_FAILED, articleId: $article->getKey());
    }

    public function publicationBlocked(Article $article, string $reason): void
    {
        $this->raise(Warning::TYPE_PUBLICATION_BLOCKED, Warning::SEVERITY_WARNING, $article->superblog_id, $reason, articleId: $article->getKey());
    }

    public function publicationBlockedResolved(Article $article): void
    {
        $this->resolve(Warning::TYPE_PUBLICATION_BLOCKED, articleId: $article->getKey());
    }

    // Backlink cleanup no longer fails (links are only unwrapped since 9 December 2026), so no new warnings of this
    // type are raised; older open ones still close when their article is published again.
    public function backlinkCleanupResolved(Article $article): void
    {
        $this->resolve(Warning::TYPE_BACKLINK_CLEANUP_FAILED, articleId: $article->getKey());
    }

    public function aiServiceUnavailable(string $message): void
    {
        $this->raise(Warning::TYPE_AI_SERVICE_UNAVAILABLE, Warning::SEVERITY_ERROR, null, $message);
    }

    public function aiServiceRecovered(): void
    {
        $this->resolve(Warning::TYPE_AI_SERVICE_UNAVAILABLE);
    }

    private function raise(string $type, string $severity, ?int $superblogId, string $message, ?int $rssSourceId = null, ?int $articleId = null): void
    {
        $message = Str::limit($message, 490);
        $open = $this->openQuery($type, $rssSourceId, $articleId)->first();

        if ($open) {
            $open->forceFill([
                'message' => $message,
                'occurrences' => $open->occurrences + 1,
                'last_occurred_at' => now(),
            ])->save();

            return;
        }

        Warning::query()->create([
            'superblog_id' => $superblogId,
            'type' => $type,
            'severity' => $severity,
            'rss_source_id' => $rssSourceId,
            'article_id' => $articleId,
            'message' => $message,
            'last_occurred_at' => now(),
        ]);
    }

    private function resolve(string $type, ?int $rssSourceId = null, ?int $articleId = null): void
    {
        $this->openQuery($type, $rssSourceId, $articleId)->update(['resolved_at' => now(), 'updated_at' => now()]);
    }

    private function openQuery(string $type, ?int $rssSourceId, ?int $articleId)
    {
        return Warning::query()->open()->where('type', $type)
            ->where('rss_source_id', $rssSourceId)
            ->where('article_id', $articleId);
    }
}
