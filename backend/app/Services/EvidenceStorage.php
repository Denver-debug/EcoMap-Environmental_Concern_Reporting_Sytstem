<?php

namespace App\Services;

use App\Enums\EvidencePurpose;
use App\Models\ConcernEvidence;
use App\Models\ConcernResponse;
use App\Models\EnvironmentalConcern;
use App\Models\Resolution;
use App\Models\User;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Stores evidence photos on a private disk. Every image is decoded and
 * re-encoded ({@see ImageEncoder}), which strips EXIF metadata (including
 * GPS tags) and rejects files that are not genuine images. A small JPEG
 * preview is kept next to each photo for lists and galleries.
 */
class EvidenceStorage
{
    /**
     * Paths written during the current operation, so a failed transaction
     * can remove orphaned files.
     *
     * @var list<string>
     */
    private array $written = [];

    public function __construct(private readonly ImageEncoder $images) {}

    public function store(
        EnvironmentalConcern $concern,
        UploadedFile $file,
        User $uploader,
        EvidencePurpose $purpose,
        ?ConcernResponse $response = null,
        ?Resolution $resolution = null,
    ): ConcernEvidence {
        $encoded = $this->images->encode($file);

        $disk = (string) config('ecomap.evidence.disk', 'local');
        $path = sprintf('evidence/%d/%d/%s.%s', $concern->municipality_id, $concern->id, Str::uuid()->toString(), $encoded['extension']);

        Storage::disk($disk)->put($path, $encoded['bytes']);
        $this->written[] = $disk.'::'.$path;

        if ($encoded['thumbnail'] !== null) {
            Storage::disk($disk)->put(self::thumbnailPath($path), $encoded['thumbnail']);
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
            'mime_type' => $encoded['mime'],
            'size_bytes' => strlen($encoded['bytes']),
            'width' => $encoded['width'],
            'height' => $encoded['height'],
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
            $thumbnail = $this->images->thumbnailOf($disk->exists($evidence->path) ? (string) $disk->get($evidence->path) : '');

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
}
