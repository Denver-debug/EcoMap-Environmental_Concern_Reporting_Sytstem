<?php

namespace App\Services;

use App\Enums\EvidencePurpose;
use App\Models\ConcernEvidence;
use App\Models\ConcernResponse;
use App\Models\EnvironmentalConcern;
use App\Models\Resolution;
use App\Models\User;
use GdImage;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Stores evidence photos on a private disk. Every image is decoded and
 * re-encoded, which strips EXIF metadata (including GPS tags) and rejects
 * files that are not genuine images. A small JPEG preview is kept next to
 * each photo for lists and galleries.
 */
class EvidenceStorage
{
    /**
     * Longest edge of a preview, in pixels: sharp for list thumbnails and
     * gallery tiles on high-density screens.
     */
    private const THUMBNAIL_DIMENSION = 480;

    /**
     * Paths written during the current operation, so a failed transaction
     * can remove orphaned files.
     *
     * @var list<string>
     */
    private array $written = [];

    public function store(
        EnvironmentalConcern $concern,
        UploadedFile $file,
        User $uploader,
        EvidencePurpose $purpose,
        ?ConcernResponse $response = null,
        ?Resolution $resolution = null,
    ): ConcernEvidence {
        [$bytes, $mime, $extension, $width, $height, $thumbnail] = $this->reencode($file);

        $disk = (string) config('ecomap.evidence.disk', 'local');
        $path = sprintf('evidence/%d/%d/%s.%s', $concern->municipality_id, $concern->id, Str::uuid()->toString(), $extension);

        Storage::disk($disk)->put($path, $bytes);
        $this->written[] = $disk.'::'.$path;

        if ($thumbnail !== null) {
            Storage::disk($disk)->put(self::thumbnailPath($path), $thumbnail);
            $this->written[] = $disk.'::'.self::thumbnailPath($path);
        }

        return ConcernEvidence::query()->create([
            'environmental_concern_id' => $concern->id,
            'uploaded_by_id' => $uploader->id,
            'concern_response_id' => $response?->id,
            'resolution_id' => $resolution?->id,
            'purpose' => $purpose,
            'disk' => $disk,
            'path' => $path,
            'original_name' => Str::limit($file->getClientOriginalName(), 200, ''),
            'mime_type' => $mime,
            'size_bytes' => strlen($bytes),
            'width' => $width,
            'height' => $height,
        ]);
    }

    /**
     * @param  array<int, UploadedFile>  $files
     */
    public function storeMany(
        EnvironmentalConcern $concern,
        array $files,
        User $uploader,
        EvidencePurpose $purpose,
        ?ConcernResponse $response = null,
        ?Resolution $resolution = null,
    ): void {
        foreach ($files as $file) {
            $this->store($concern, $file, $uploader, $purpose, $response, $resolution);
        }
    }

    /**
     * Remove files written by this instance; call when the surrounding
     * database transaction fails.
     */
    public function discardWritten(): void
    {
        foreach ($this->written as $entry) {
            [$disk, $path] = explode('::', $entry, 2);
            Storage::disk($disk)->delete($path);
        }

        $this->written = [];
    }

    public function forgetWritten(): void
    {
        $this->written = [];
    }

    public function response(ConcernEvidence $evidence): StreamedResponse
    {
        $extension = pathinfo($evidence->path, PATHINFO_EXTENSION);

        return Storage::disk($evidence->disk)->response(
            $evidence->path,
            sprintf('%s-%d.%s', $evidence->purpose->value, $evidence->id, $extension),
            [
                'Content-Type' => $evidence->mime_type,
                'Cache-Control' => 'private, max-age=600',
                'X-Content-Type-Options' => 'nosniff',
            ],
            'inline',
        );
    }

    /**
     * Where the preview of an evidence file is stored, next to the original.
     */
    public static function thumbnailPath(string $path): string
    {
        return (string) preg_replace('/\.[^.\/]+$/', '', $path).'.thumb.jpg';
    }

    /**
     * Stream the preview. Photos stored before previews existed get one on
     * first request; if a preview cannot be made, the original is served.
     */
    public function thumbnailResponse(ConcernEvidence $evidence): StreamedResponse
    {
        $disk = Storage::disk($evidence->disk);
        $path = self::thumbnailPath($evidence->path);

        if (! $disk->exists($path)) {
            $contents = $disk->exists($evidence->path) ? (string) $disk->get($evidence->path) : '';
            $size = $contents !== '' ? @getimagesizefromstring($contents) : false;
            $image = $size !== false && self::decodable($size[0], $size[1]) ? @imagecreatefromstring($contents) : false;
            $thumbnail = $image instanceof GdImage ? $this->thumbnail($image) : null;

            if ($image instanceof GdImage) {
                imagedestroy($image);
            }

            if ($thumbnail === null) {
                return $this->response($evidence);
            }

            $disk->put($path, $thumbnail);
        }

        return $disk->response(
            $path,
            sprintf('%s-%d-preview.jpg', $evidence->purpose->value, $evidence->id),
            [
                'Content-Type' => 'image/jpeg',
                'Cache-Control' => 'private, max-age=600',
                'X-Content-Type-Options' => 'nosniff',
            ],
            'inline',
        );
    }

    /**
     * @return array{0: string, 1: string, 2: string, 3: int, 4: int, 5: string|null}
     */
    private function reencode(UploadedFile $file): array
    {
        $size = @getimagesize($file->getRealPath());

        if ($size !== false && ! self::decodable($size[0], $size[1])) {
            throw ValidationException::withMessages(['photos' => 'One of the photos is too large in pixel size. Use a smaller photo.']);
        }

        $contents = (string) file_get_contents($file->getRealPath());
        $image = $size !== false ? @imagecreatefromstring($contents) : false;

        if (! $image instanceof GdImage) {
            throw ValidationException::withMessages(['photos' => 'One of the photos could not be read as an image.']);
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
            throw ValidationException::withMessages(['photos' => 'One of the photos could not be processed.']);
        }

        return [$bytes, $mime, $extension, $width, $height, $thumbnail];
    }

    /**
     * Whether an image of this size may be opened. Decoding needs about four
     * bytes per pixel whatever the file size, so the header is checked first.
     */
    private static function decodable(int $width, int $height): bool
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
