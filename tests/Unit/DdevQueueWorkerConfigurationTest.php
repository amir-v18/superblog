<?php

namespace Tests\Unit;

use PHPUnit\Framework\TestCase;

class DdevQueueWorkerConfigurationTest extends TestCase
{
    public function test_ddev_supervises_a_queue_worker_without_changing_production_configuration(): void
    {
        $configuration = file_get_contents(dirname(__DIR__, 2).'/.ddev/config.yaml');

        $this->assertIsString($configuration);
        $this->assertStringContainsString('web_extra_daemons:', $configuration);
        $this->assertStringContainsString('name: "laravel-queue-worker"', $configuration);
        $this->assertStringContainsString('php artisan queue:work --sleep=3 --tries=3 --timeout=90 --max-time=3600', $configuration);
        $this->assertStringContainsString('directory: /var/www/html', $configuration);
    }
}
