<?php

namespace Tests\Feature;

use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

/** superblog:copy-article-media-to-s3 copies every local image with its path and never touches the local files. */
class CopyArticleMediaToS3Test extends TestCase
{
    public function test_it_refuses_while_the_article_media_disk_is_local(): void
    {
        $this->artisan('superblog:copy-article-media-to-s3')
            ->expectsOutputToContain('ARTICLE_MEDIA_DRIVER=s3')
            ->assertFailed();
    }

    public function test_it_copies_missing_files_skips_copied_ones_and_keeps_the_local_files(): void
    {
        config(['filesystems.disks.article_media.driver' => 's3']);
        $local = Storage::fake('article_media_local');
        $s3 = Storage::fake('article_media');
        $local->put('articles/1/bild.jpg', 'jpeg-1');
        $local->put('articles/2/foto.webp', 'webp-2');
        $s3->put('articles/2/foto.webp', 'webp-2');

        $this->artisan('superblog:copy-article-media-to-s3', ['--dry-run' => true])
            ->expectsOutputToContain('Would copy articles/1/bild.jpg')
            ->assertSuccessful();
        $s3->assertMissing('articles/1/bild.jpg');

        $this->artisan('superblog:copy-article-media-to-s3')
            ->expectsOutputToContain('Copied 1, already in S3 1, failed 0')
            ->assertSuccessful();

        $this->assertSame('jpeg-1', $s3->get('articles/1/bild.jpg'));
        $local->assertExists(['articles/1/bild.jpg', 'articles/2/foto.webp']);
    }
}
