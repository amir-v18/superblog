<?php

namespace App\Support;

use App\Jobs\RewriteRssArticle;
use InvalidArgumentException;

class ArticleRewriteTimeoutConfiguration
{
    private const PROVIDER_SETTINGS = [
        'openai' => 'OPENAI_ARTICLE_TIMEOUT',
        'anthropic' => 'ANTHROPIC_ARTICLE_TIMEOUT',
        'gemini' => 'GEMINI_ARTICLE_TIMEOUT',
    ];

    private const QUEUE_RETRY_SETTINGS = [
        'database' => 'DB_QUEUE_RETRY_AFTER',
        'beanstalkd' => 'BEANSTALKD_QUEUE_RETRY_AFTER',
        'redis' => 'REDIS_QUEUE_RETRY_AFTER',
    ];

    public function validate(): void
    {
        $provider = config('services.article_rewriter.provider');
        if (! is_string($provider) || ! isset(self::PROVIDER_SETTINGS[$provider])) {
            throw new InvalidArgumentException('ARTICLE_REWRITE_PROVIDER must be openai, anthropic, or gemini.');
        }

        $providerTimeout = config("services.article_rewriter.providers.{$provider}.timeout");
        if (! is_numeric($providerTimeout)
            || (int) $providerTimeout < 1
            || (int) $providerTimeout >= RewriteRssArticle::TIMEOUT_SECONDS) {
            $setting = self::PROVIDER_SETTINGS[$provider];

            throw new InvalidArgumentException(sprintf(
                '%s must be a positive number of seconds shorter than the %d-second rewrite job timeout.',
                $setting,
                RewriteRssArticle::TIMEOUT_SECONDS,
            ));
        }

        $queueConnection = config('queue.default');
        $queueConnections = $queueConnection === 'failover'
            ? config('queue.connections.failover.connections', [])
            : [$queueConnection];

        foreach ($queueConnections as $connection) {
            $retryAfter = config("queue.connections.{$connection}.retry_after");
            if ($retryAfter === null) {
                continue;
            }

            if (! is_numeric($retryAfter) || (int) $retryAfter <= RewriteRssArticle::TIMEOUT_SECONDS) {
                $setting = self::QUEUE_RETRY_SETTINGS[$connection] ?? "queue.connections.{$connection}.retry_after";
                throw new InvalidArgumentException(sprintf(
                    '%s must be greater than the %d-second rewrite job timeout.',
                    $setting,
                    RewriteRssArticle::TIMEOUT_SECONDS,
                ));
            }
        }
    }
}
