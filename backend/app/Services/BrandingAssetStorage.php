<?php

namespace App\Services;

use App\Models\User;
use GdImage;
use Illuminate\Contracts\Filesystem\Filesystem;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpFoundation\Response;

/**
 * Logos and the favicon. Uploads are decoded and re-encoded with GD (which
 * drops metadata and anything that is not pixels), kept on the private disk,
 * and served by the API with long-lived, content-addressed URLs.
 */
class BrandingAssetStorage
{
    private const MAX_DIMENSION = 1024;

    private const FAVICON_DIMENSION = 256;

    public function __construct(private readonly SystemSettings $settings) {}

    public function store(string $slot, UploadedFile $file, User $actor): void
    {
        [$bytes, $mime, $extension, $width, $height] = $this->reencode($file, $slot === 'favicon' ? self::FAVICON_DIMENSION : self::MAX_DIMENSION, $slot === 'favicon');

        $path = sprintf('branding/%s-%s.%s', $slot, Str::uuid(), $extension);
        $this->disk()->put($path, $bytes);
        $previous = $this->settings->get("branding.assets.{$slot}");

        try {
            $this->settings->update(["branding.assets.{$slot}" => [
                'path' => $path,
                'mime' => $mime,
                'width' => $width,
                'height' => $height,
                'version' => substr(hash('sha256', $bytes), 0, 12),
            ]], $actor, 'settings.asset_uploaded');
        } catch (\Throwable $exception) {
            $this->disk()->delete($path);

            throw $exception;
        }

        $this->deleteFile($previous);
    }

    public function remove(string $slot, User $actor): void
    {
        $previous = $this->settings->get("branding.assets.{$slot}");

        if ($previous === null) {
            return;
        }

        $this->settings->update(["branding.assets.{$slot}" => null], $actor, 'settings.asset_removed');
        $this->deleteFile($previous);
    }

    public function response(string $slot): Response
    {
        $asset = $this->settings->get("branding.assets.{$slot}");

        abort_unless(is_array($asset) && isset($asset['path']) && $this->disk()->exists($asset['path']), 404);

        return $this->disk()->response($asset['path'], null, [
            'Content-Type' => $asset['mime'],
            // URLs carry ?v=<content hash>, so a new upload gets a new URL.
            'Cache-Control' => 'public, max-age=31536000, immutable',
            'X-Content-Type-Options' => 'nosniff',
            'Content-Security-Policy' => "default-src 'none'",
            'Cross-Origin-Resource-Policy' => 'cross-origin',
        ], 'inline');
    }

    private function disk(): Filesystem
    {
        return Storage::disk((string) config('ecomap.branding_disk', 'local'));
    }

    private function deleteFile(mixed $asset): void
    {
        if (is_array($asset) && isset($asset['path'])) {
            $this->disk()->delete($asset['path']);
        }
    }

    /**
     * @return array{0: string, 1: string, 2: string, 3: int, 4: int}
     */
    private function reencode(UploadedFile $file, int $maxDimension, bool $forcePng): array
    {
        $image = @imagecreatefromstring((string) file_get_contents($file->getRealPath()));

        if (! $image instanceof GdImage) {
            throw ValidationException::withMessages(['file' => 'The file could not be read as an image.']);
        }

        $image = $this->constrain($image, $maxDimension);
        $mime = $forcePng ? 'image/png' : $file->getMimeType();
        imagesavealpha($image, true);

        ob_start();
        [$mime, $extension] = match ($mime) {
            'image/jpeg' => [imagejpeg($image, null, 90) ? 'image/jpeg' : null, 'jpg'],
            'image/webp' => [imagewebp($image, null, 90) ? 'image/webp' : null, 'webp'],
            default => [imagepng($image, null, 6) ? 'image/png' : null, 'png'],
        };
        $bytes = (string) ob_get_clean();
        $width = imagesx($image);
        $height = imagesy($image);
        imagedestroy($image);

        if ($mime === null || $bytes === '') {
            throw ValidationException::withMessages(['file' => 'The image could not be processed.']);
        }

        return [$bytes, $mime, $extension, $width, $height];
    }

    /**
     * Scale down to fit, keeping transparency.
     */
    private function constrain(GdImage $image, int $maxDimension): GdImage
    {
        $width = imagesx($image);
        $height = imagesy($image);
        $scale = min(1, $maxDimension / max($width, $height));

        if ($scale >= 1) {
            return $image;
        }

        $targetWidth = max(1, (int) round($width * $scale));
        $targetHeight = max(1, (int) round($height * $scale));
        $canvas = imagecreatetruecolor($targetWidth, $targetHeight);
        imagealphablending($canvas, false);
        imagesavealpha($canvas, true);
        imagefill($canvas, 0, 0, (int) imagecolorallocatealpha($canvas, 0, 0, 0, 127));
        imagecopyresampled($canvas, $image, 0, 0, 0, 0, $targetWidth, $targetHeight, $width, $height);
        imagedestroy($image);

        return $canvas;
    }
}
