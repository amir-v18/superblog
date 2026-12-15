<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\Storage;
use Throwable;

/**
 * Copies the local article images to the S3 article_media disk, with the same paths, so existing Media rows and
 * published snapshots keep working. Never deletes or changes a local file; files already in S3 with the same size are
 * skipped, so it is safe to run again.
 */
class CopyArticleMediaToS3 extends Command
{
    protected $signature = 'superblog:copy-article-media-to-s3 {--dry-run : List what would be copied without copying}';

    protected $description = 'Copy local article images to the S3 article_media disk (local files are kept)';

    public function handle(): int
    {
        if (config('filesystems.disks.article_media.driver') !== 's3') {
            $this->error('The article_media disk is not S3. Set ARTICLE_MEDIA_DRIVER=s3 and the AWS_ settings first.');

            return self::FAILURE;
        }

        $local = Storage::disk('article_media_local');
        $s3 = Storage::disk('article_media');
        $dryRun = (bool) $this->option('dry-run');
        $copied = $skipped = 0;
        $failed = [];

        foreach ($local->allFiles() as $path) {
            try {
                $size = $local->size($path);

                if ($s3->exists($path) && $s3->size($path) === $size) {
                    $skipped++;

                    continue;
                }

                if ($dryRun) {
                    $this->line("Would copy {$path}");
                    $copied++;

                    continue;
                }

                $stream = $local->readStream($path);
                try {
                    $s3->writeStream($path, $stream);
                } finally {
                    if (is_resource($stream)) {
                        fclose($stream);
                    }
                }

                if ($s3->size($path) !== $size) {
                    throw new \RuntimeException('size differs after copying');
                }

                $copied++;
            } catch (Throwable $exception) {
                $failed[] = $path;
                $this->error("Failed {$path}: {$exception->getMessage()}");
            }
        }

        $this->info(sprintf(
            '%s %d, already in S3 %d, failed %d. Local files were not changed.',
            $dryRun ? 'Would copy' : 'Copied',
            $copied,
            $skipped,
            count($failed),
        ));

        return $failed === [] ? self::SUCCESS : self::FAILURE;
    }
}
