<?php

namespace Tests\Unit;

use App\Support\ArticleImageProcessor;
use Illuminate\Http\UploadedFile;
use PHPUnit\Framework\TestCase;

class ArticleImageProcessorTest extends TestCase
{
    public function test_jpeg_exif_orientation_is_applied_and_metadata_is_removed(): void
    {
        if (! extension_loaded('gd') || ! extension_loaded('exif')) {
            $this->markTestSkipped('GD and EXIF are required to verify JPEG orientation and metadata stripping.');
        }

        $image = imagecreatetruecolor(30, 20);
        ob_start();
        imagejpeg($image);
        $jpeg = (string) ob_get_clean();
        unset($image);

        $exif = $this->orientationExif(6);
        $withMetadata = substr($jpeg, 0, 2)
            ."\xFF\xE1".pack('n', strlen($exif) + 2).$exif
            .substr($jpeg, 2);
        $path = tempnam(sys_get_temp_dir(), 'article-exif-');
        file_put_contents($path, $withMetadata);

        try {
            $sourceMetadata = @exif_read_data($path, 'IFD0');
            $this->assertSame(6, $sourceMetadata['Orientation'] ?? null);

            $processed = (new ArticleImageProcessor)->process(new UploadedFile($path, 'portrait.jpg', 'image/jpeg', null, true));
            $dimensions = getimagesizefromstring($processed['contents']);

            $this->assertSame('image/jpeg', $processed['mime_type']);
            $this->assertSame('jpg', $processed['extension']);
            $this->assertSame([20, 30], [$dimensions[0], $dimensions[1]]);
            $this->assertStringNotContainsString("Exif\0\0", $processed['contents']);
        } finally {
            @unlink($path);
        }
    }

    private function orientationExif(int $orientation): string
    {
        $tiff = 'II'.pack('vV', 42, 8)
            .pack('v', 1)
            .pack('vvVvv', 0x0112, 3, 1, $orientation, 0)
            .pack('V', 0);

        return "Exif\0\0".$tiff;
    }
}
