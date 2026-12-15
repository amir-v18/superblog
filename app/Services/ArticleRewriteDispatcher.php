<?php

namespace App\Services;

use App\Jobs\RewriteRssArticle;
use App\Models\Article;
use App\Support\ArticleWorkingFingerprint;
use Illuminate\Support\Str;

class ArticleRewriteDispatcher
{
    public function __construct(private readonly ArticleWorkingFingerprint $fingerprints) {}

    public function queue(Article $article): void
    {
        abort_unless($article->source_type === 'rss' && $article->status !== 'published', 422);

        $token = (string) Str::uuid();
        $article->forceFill([
            'ai_status' => 'queued',
            'ai_error' => null,
            'ai_attempts' => 0,
            'ai_job_token' => $token,
            'ai_processing_started_at' => null,
            'is_selected_for_publication' => false,
        ])->save();

        RewriteRssArticle::dispatch(
            (int) $article->getKey(),
            $token,
            $this->fingerprints->for($article),
        )->afterCommit();
    }
}
