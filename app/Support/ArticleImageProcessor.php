<?php

namespace App\Support;

use Illuminate\Http\UploadedFile;
use Illuminate\Validation\ValidationException;

/** Re-encodes uploads to remove embedded metadata while retaining JPEG orientation. */
class ArticleImageProcessor
{
    /** @return array{contents: string, extension: string, mime_type: string} */
    public function process(UploadedFile $file): array
    {
        if (! function_exists('imagecreatefromstring') || ! function_exists('imagejpeg') || ! function_exists('imagepng')) {
            $this->fail();
        }

        $path = $file->getRealPath();
        if (! is_string($path)) {
            $this->fail();
        }
        $source = file_get_contents($path);
        $imageInfo = is_string($source) ? getimagesizefromstring($source) : false;
        $mime = is_array($imageInfo) ? ($imageInfo['mime'] ?? null) : null;
        $formats = [
            'image/jpeg' => ['extension' => 'jpg', 'encoder' => 'imagejpeg'],
            'image/png' => ['extension' => 'png', 'encoder' => 'imagepng'],
            'image/webp' => ['extension' => 'webp', 'encoder' => 'imagewebp'],
        ];

        if (! is_string($source) || ! is_string($mime) || ! isset($formats[$mime])) {
            $this->fail();
        }

        $image = @imagecreatefromstring($source);
        if ($image === false) {
            $this->fail();
        }

        try {
            if ($this->hasExifMetadata($source, $mime)) {
                $this->applyOrientation($image, $path);
            } else {
                imagealphablending($image, false);
                imagesavealpha($image, true);
            }

            $encoder = $formats[$mime]['encoder'];
            if (! function_exists($encoder)) {
                $this->fail();
            }

            ob_start();
            $encoded = $mime === 'image/jpeg'
                ? imagejpeg($image, null, 90)
                : ($mime === 'image/png' ? imagepng($image, null, 6) : imagewebp($image, null, 90));
            $contents = ob_get_clean();

            if (! $encoded || ! is_string($contents) || $contents === '') {
                $this->fail();
            }
            if ($this->containsMetadata($contents, $mime)) {
                $this->fail();
            }

            return [
                'contents' => $contents,
                'extension' => $formats[$mime]['extension'],
                'mime_type' => $mime,
            ];
        } finally {
            unset($image);
        }
    }

    private function applyOrientation(\GdImage &$image, string $path): void
    {
        if (! function_exists('exif_read_data')) {
            $this->fail();
        }
        $metadata = @exif_read_data($path, 'IFD0');
        if (! is_array($metadata)) {
            $this->fail();
        }
        $orientation = is_array($metadata) ? (int) ($metadata['Orientation'] ?? 1) : 1;
        if ($orientation < 1 || $orientation > 8) {
            $this->fail();
        }

        $rotation = match ($orientation) {
            3 => 180,
            5, 6 => -90,
            7, 8 => 90,
            default => 0,
        };

        if ($rotation !== 0) {
            $rotated = imagerotate($image, $rotation, 0);
            if ($rotated === false) {
                $this->fail();
            }
            $image = $rotated;
        }

        if (in_array($orientation, [2, 4, 5, 7], true)) {
            $flip = $orientation === 4 ? IMG_FLIP_VERTICAL : IMG_FLIP_HORIZONTAL;
            if (! imageflip($image, $flip)) {
                $this->fail();
            }
        }
    }

    private function hasExifMetadata(string $contents, string $mime): bool
    {
        if ($mime === 'image/jpeg' && str_starts_with($contents, "\xFF\xD8")) {
            $offset = 2;
            $length = strlen($contents);
            while ($offset + 4 < $length && ord($contents[$offset]) === 0xFF) {
                $marker = ord($contents[$offset + 1]);
                if ($marker === 0xDA || $marker === 0xD9) {
                    break;
                }
                $segmentLength = unpack('nlength', substr($contents, $offset + 2, 2))['length'] ?? 0;
                if ($segmentLength < 2 || $offset + 2 + $segmentLength > $length) {
                    return false;
                }
                if ($marker === 0xE1 && substr($contents, $offset + 4, 6) === "Exif\0\0") {
                    return true;
                }
                $offset += 2 + $segmentLength;
            }
        }

        if ($mime === 'image/png') {
            $offset = 8;
            $length = strlen($contents);
            while ($offset + 12 <= $length) {
                $chunkLength = unpack('Nlength', substr($contents, $offset, 4))['length'] ?? 0;
                $type = substr($contents, $offset + 4, 4);
                if ($offset + 12 + $chunkLength > $length) {
                    return false;
                }
                if ($type === 'eXIf') {
                    return true;
                }
                $offset += 12 + $chunkLength;
                if ($type === 'IEND') {
                    break;
                }
            }
        }

        if ($mime === 'image/webp' && str_starts_with($contents, 'RIFF') && substr($contents, 8, 4) === 'WEBP') {
            $offset = 12;
            $length = strlen($contents);
            while ($offset + 8 <= $length) {
                $type = substr($contents, $offset, 4);
                $chunkLength = unpack('Vlength', substr($contents, $offset + 4, 4))['length'] ?? 0;
                if ($offset + 8 + $chunkLength > $length) {
                    return false;
                }
                if ($type === 'EXIF') {
                    return true;
                }
                $offset += 8 + $chunkLength + ($chunkLength % 2);
            }
        }

        return false;
    }

    private function containsMetadata(string $contents, string $mime): bool
    {
        if ($mime === 'image/jpeg') {
            $offset = 2;
            $length = strlen($contents);
            while ($offset + 4 < $length && ord($contents[$offset]) === 0xFF) {
                $marker = ord($contents[$offset + 1]);
                if ($marker === 0xDA || $marker === 0xD9) {
                    break;
                }
                $segmentLength = unpack('nlength', substr($contents, $offset + 2, 2))['length'] ?? 0;
                if ($segmentLength < 2 || $offset + 2 + $segmentLength > $length) {
                    return true;
                }
                if (in_array($marker, [0xE1, 0xE2, 0xED], true)) {
                    return true;
                }
                $offset += 2 + $segmentLength;
            }

            return false;
        }

        if ($mime === 'image/png') {
            $offset = 8;
            $length = strlen($contents);
            while ($offset + 12 <= $length) {
                $chunkLength = unpack('Nlength', substr($contents, $offset, 4))['length'] ?? 0;
                $type = substr($contents, $offset + 4, 4);
                if ($offset + 12 + $chunkLength > $length) {
                    return true;
                }
                if (in_array($type, ['eXIf', 'tEXt', 'iTXt', 'zTXt'], true)) {
                    return true;
                }
                $offset += 12 + $chunkLength;
                if ($type === 'IEND') {
                    break;
                }
            }

            return false;
        }

        if (str_starts_with($contents, 'RIFF') && substr($contents, 8, 4) === 'WEBP') {
            $offset = 12;
            $length = strlen($contents);
            while ($offset + 8 <= $length) {
                $type = substr($contents, $offset, 4);
                $chunkLength = unpack('Vlength', substr($contents, $offset + 4, 4))['length'] ?? 0;
                if ($offset + 8 + $chunkLength > $length) {
                    return true;
                }
                if (in_array($type, ['EXIF', 'XMP '], true)) {
                    return true;
                }
                $offset += 8 + $chunkLength + ($chunkLength % 2);
            }

            return false;
        }

        return true;
    }

    private function fail(): never
    {
        throw ValidationException::withMessages([
            'image' => 'Bilden kunde inte behandlas säkert. Kontrollera formatet och försök igen.',
        ]);
    }
}
