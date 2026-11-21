<?php

namespace App\Services;

use GdImage;
use Illuminate\Http\UploadedFile;
use Illuminate\Validation\ValidationException;

/**
 * Decodes and re-encodes uploaded photos with GD. Re-encoding strips EXIF
 * metadata (including GPS tags) and rejects files that are not genuine
 * images; phone orientation is applied first so photos stay upright. Used
 * for report evidence and gallery posts.
 */
class ImageEncoder
{
    /**
     * Longest edge of a preview, in pixels: sharp for list thumbnails and
     * gallery tiles on high-density screens.
     */
    public const THUMBNAIL_DIMENSION = 480;

    /**
     * @param  string  $field  the form field validation errors are reported on
     * @return array{bytes: string, mime: string, extension: string, width: int, height: int, thumbnail: string|null}
     */
    public function encode(UploadedFile $file, string $field = 'photos'): array
    {
        $size = @getimagesize($file->getRealPath());

        if ($size !== false && ! self::decodable($size[0], $size[1])) {
            throw ValidationException::withMessages([$field => 'One of the photos is too large in pixel size. Use a smaller photo.']);
        }

        $contents = (string) file_get_contents($file->getRealPath());
        $image = $size !== false ? @imagecreatefromstring($contents) : false;

        if (! $image instanceof GdImage) {
            throw ValidationException::withMessages([$field => 'One of the photos could not be read as an image.']);
        }

        $mime = $file->getMimeType();

        if ($mime === 'image/jpeg') {
            $image = $this->applyOrientation($image, $file->getRealPath());
        }

        $image = $this->constrain($image, (int) config('ecomap.evidence.max_dimension', 2400));
        $width = imagesx($image);
        $height = imagesy($image);

        if ($mime === 'image/png' || $mime === 'image/webp') {
            imagesavealpha($image, true);
        }

        ob_start();

        [$mime, $extension] = match ($mime) {
            'image/png' => [imagepng($image, null, 6) ? 'image/png' : null, 'png'],
            'image/webp' => [imagewebp($image, null, 82) ? 'image/webp' : null, 'webp'],
            default => [imagejpeg($image, null, 85) ? 'image/jpeg' : null, 'jpg'],
        };

        $bytes = (string) ob_get_clean();
        $thumbnail = $this->thumbnail($image);
        imagedestroy($image);

        if ($mime === null || $bytes === '') {
            throw ValidationException::withMessages([$field => 'One of the photos could not be processed.']);
        }

        return ['bytes' => $bytes, 'mime' => $mime, 'extension' => $extension, 'width' => $width, 'height' => $height, 'thumbnail' => $thumbnail];
    }

    /**
     * A JPEG preview of stored image bytes, or null when they cannot be
     * decoded (for files stored before previews existed).
     */
    public function thumbnailOf(string $contents): ?string
    {
        $size = $contents !== '' ? @getimagesizefromstring($contents) : false;
        $image = $size !== false && self::decodable($size[0], $size[1]) ? @imagecreatefromstring($contents) : false;

        if (! $image instanceof GdImage) {
            return null;
        }

        $thumbnail = $this->thumbnail($image);
        imagedestroy($image);

        return $thumbnail;
    }

    /**
     * Whether an image of this size may be opened. Decoding needs about four
     * bytes per pixel whatever the file size, so the header is checked first.
     */
    public static function decodable(int $width, int $height): bool
    {
        return $width > 0 && $height > 0
            && $width * $height <= (float) config('ecomap.evidence.max_megapixels', 24) * 1_000_000;
    }

    /**
     * JPEG preview no larger than THUMBNAIL_DIMENSION, with transparent areas
     * flattened onto white. Returns null if encoding fails.
     */
    private function thumbnail(GdImage $image): ?string
    {
        $width = imagesx($image);
        $height = imagesy($image);
        $scale = min(1, self::THUMBNAIL_DIMENSION / max($width, $height));
        $thumbWidth = max(1, (int) round($width * $scale));
        $thumbHeight = max(1, (int) round($height * $scale));

        $canvas = imagecreatetruecolor($thumbWidth, $thumbHeight);

        if (! $canvas instanceof GdImage) {
            return null;
        }

        imagefill($canvas, 0, 0, (int) imagecolorallocate($canvas, 255, 255, 255));
        imagecopyresampled($canvas, $image, 0, 0, 0, 0, $thumbWidth, $thumbHeight, $width, $height);

        ob_start();
        $encoded = imagejpeg($canvas, null, 75);
        $bytes = (string) ob_get_clean();
        imagedestroy($canvas);

        return $encoded && $bytes !== '' ? $bytes : null;
    }

    /**
     * Re-encoding drops the EXIF orientation flag, so rotate the pixels
     * first to keep phone photos upright.
     */
    private function applyOrientation(GdImage $image, string $path): GdImage
    {
        if (! function_exists('exif_read_data')) {
            return $image;
        }

        $exif = @exif_read_data($path);
        $orientation = is_array($exif) ? (int) ($exif['Orientation'] ?? 1) : 1;

        $rotated = match ($orientation) {
            3 => imagerotate($image, 180, 0),
            6 => imagerotate($image, -90, 0),
            8 => imagerotate($image, 90, 0),
            default => $image,
        };

        return $rotated instanceof GdImage ? $rotated : $image;
    }

    private function constrain(GdImage $image, int $maxDimension): GdImage
    {
        $width = imagesx($image);
        $height = imagesy($image);
        $longest = max($width, $height);

        if ($longest <= $maxDimension || $maxDimension <= 0) {
            return $image;
        }

        $scale = $maxDimension / $longest;
        $resized = imagescale($image, max(1, (int) round($width * $scale)), max(1, (int) round($height * $scale)));

        if (! $resized instanceof GdImage) {
            return $image;
        }

        imagedestroy($image);

        return $resized;
    }
}
