<?php

namespace Tests\Feature\Admin;

use App\Jobs\RewriteRssArticle;
use App\Support\ArticleRewriteTimeoutConfiguration;
use InvalidArgumentException;
use Tests\TestCase;

class ArticleRewriteTimeoutConfigurationTest extends TestCase
{
    public function test_default_provider_and_database_queue_timeouts_are_valid(): void
    {
        config()->set('queue.default', 'database');
        config()->set('queue.connections.database.retry_after', 90);

        foreach (['openai', 'anthropic', 'gemini'] as $provider) {
            config()->set('services.article_rewriter.provider', $provider);
            config()->set("services.article_rewriter.providers.{$provider}.timeout", 45);

            app(ArticleRewriteTimeoutConfiguration::class)->validate();
        }

        $this->assertSame(75, (new RewriteRssArticle(1, 'token', 'fingerprint'))->timeout);
    }

    public function test_provider_timeout_must_be_shorter_than_the_job_timeout(): void
    {
        config()->set('services.article_rewriter.provider', 'anthropic');
        config()->set('services.article_rewriter.providers.anthropic.timeout', 75);

        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('ANTHROPIC_ARTICLE_TIMEOUT');

        app(ArticleRewriteTimeoutConfiguration::class)->validate();
    }

    public function test_database_retry_after_must_be_longer_than_the_job_timeout(): void
    {
        config()->set('services.article_rewriter.provider', 'gemini');
        config()->set('services.article_rewriter.providers.gemini.timeout', 45);
        config()->set('queue.default', 'database');
        config()->set('queue.connections.database.retry_after', 75);

        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('DB_QUEUE_RETRY_AFTER');

        app(ArticleRewriteTimeoutConfiguration::class)->validate();
    }

    public function test_configured_redis_retry_after_is_also_validated(): void
    {
        config()->set('services.article_rewriter.provider', 'openai');
        config()->set('services.article_rewriter.providers.openai.timeout', 45);
        config()->set('queue.default', 'redis');
        config()->set('queue.connections.redis.retry_after', 75);

        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('REDIS_QUEUE_RETRY_AFTER');

        app(ArticleRewriteTimeoutConfiguration::class)->validate();
    }

    public function test_unknown_provider_configuration_fails_with_a_clear_error(): void
    {
        config()->set('services.article_rewriter.provider', 'unknown');

        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('ARTICLE_REWRITE_PROVIDER');

        app(ArticleRewriteTimeoutConfiguration::class)->validate();
    }
}
