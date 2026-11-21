<?php

namespace App\Services;

use App\Models\GalleryMedia;
use App\Models\GalleryPost;
use App\Support\VideoMetadataStripper;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use InvalidArgumentException;
use Symfony\Component\HttpFoundation\BinaryFileResponse;
use Symfony\Component\HttpFoundation\Response;

/**
 * Stores gallery photos and videos on a private disk. Photos are
 * re-encoded like report evidence (no EXIF or GPS tags survive). Videos
 * keep their encoding, but their metadata boxes, which hold the recording
 * location, are emptied first ({@see VideoMetadataStripper}). Every file is
 * served through the API after the post's visibility check.
 */
class GalleryMediaStorage
{
    /**
     * Paths written during the current operation, so a failed transaction
     * can remove orphaned files.
     *
     * @var list<string>
     */
    private array $written = [];

    public function __construct(private readonly ImageEncoder $images) {}

    public function storeImage(GalleryPost $post, UploadedFile $file, string $role, int $position): GalleryMedia
    {
        $encoded = $this->images->encode($file, 'media');
        $path = $this->put($post, $encoded['extension'], $encoded['bytes']);

        if ($encoded['thumbnail'] !== null) {
            $this->putAt(self::thumbnailPath($path), $encoded['thumbnail']);
        }

        return GalleryMedia::query()->create([
            'gallery_post_id' => $post->id,
            'type' => GalleryMedia::IMAGE,
            'role' => $role,
            'disk' => $this->disk(),
            'path' => $path,
            'mime_type' => $encoded['mime'],
            'size_bytes' => strlen($encoded['bytes']),
            'width' => $encoded['width'],
            'height' => $encoded['height'],
            'position' => $position,
        ]);
    }

    /**
     * Store a video with its metadata removed, and the still frame the
     * uploader's browser made for it (re-encoded like any photo).
     */
    public function storeVideo(GalleryPost $post, UploadedFile $file, ?UploadedFile $poster, int $position): GalleryMedia
    {
        $mime = strtolower((string) $file->guessExtension()) === 'mov' ? 'video/quicktime' : 'video/mp4';
        $working = tempnam(sys_get_temp_dir(), 'ecomap-video-');

        if ($working === false || ! copy($file->getRealPath(), $working)) {
            throw ValidationException::withMessages(['media' => 'The video could not be processed. Please try again.']);
        }

        try {
            VideoMetadataStripper::strip($working);
            $stream = fopen($working, 'rb');
            $path = sprintf('gallery/%d/%d/%s.%s', $post->municipality_id, $post->id, Str::uuid()->toString(), $mime === 'video/quicktime' ? 'mov' : 'mp4');
            Storage::disk($this->disk())->put($path, $stream);
            $this->written[] = $this->disk().'::'.$path;

            if (is_resource($stream)) {
                fclose($stream);
            }

            $size = (int) filesize($working);
        } catch (InvalidArgumentException) {
            throw ValidationException::withMessages(['media' => 'The video could not be read. Use an MP4 or MOV video from your phone or camera.']);
        } finally {
            @unlink($working);
        }

        $posterPath = null;
        $dimensions = [null, null];

        if ($poster !== null) {
            $encoded = $this->images->encode($poster, 'video_poster');
            $posterPath = preg_replace('/\.[^.\/]+$/', '', $path).'.poster.'.$encoded['extension'];
            $this->putAt((string) $posterPath, $encoded['bytes']);
            $dimensions = [$encoded['width'], $encoded['height']];
        }

        return GalleryMedia::query()->create([
            'gallery_post_id' => $post->id,
            'type' => GalleryMedia::VIDEO,
            'role' => 'photo',
            'disk' => $this->disk(),
            'path' => $path,
            'poster_path' => $posterPath,
            'mime_type' => $mime,
            'size_bytes' => $size,
            'width' => $dimensions[0],
            'height' => $dimensions[1],
            'position' => $position,
        ]);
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

    /**
     * Delete every file of a post (when its author deletes it).
     */
    public function deleteFiles(GalleryPost $post): void
    {
        foreach ($post->media as $media) {
            Storage::disk($media->disk)->delete(array_filter([$media->path, self::thumbnailPath($media->path), $media->poster_path]));
        }
    }

    /**
     * Stream a file. `thumb` gives a photo's preview (or a video's still
     * frame); videos support byte ranges, which Safari needs to play them.
     */
    public function response(GalleryMedia $media, ?string $size): Response
    {
        $disk = Storage::disk($media->disk);
        $headers = ['Cache-Control' => 'private, max-age=600', 'X-Content-Type-Options' => 'nosniff'];

        if ($size === 'thumb') {
            $preview = $media->isVideo() ? $media->poster_path : self::thumbnailPath($media->path);

            if ($preview !== null && $disk->exists($preview)) {
                return $disk->response($preview, sprintf('gallery-%d-preview.jpg', $media->id), [...$headers, 'Content-Type' => $media->isVideo() ? (string) $disk->mimeType($preview) : 'image/jpeg'], 'inline');
            }

            abort_if($media->isVideo(), 404);
        }

        abort_unless($disk->exists($media->path), 404);
        $name = sprintf('gallery-%d.%s', $media->id, pathinfo($media->path, PATHINFO_EXTENSION));

        if ($media->isVideo() && config("filesystems.disks.{$media->disk}.driver") === 'local') {
            // Not public: these files are private to the people who may see the post.
            $response = new BinaryFileResponse($disk->path($media->path), 200, [...$headers, 'Content-Type' => $media->mime_type], false);
            $response->setContentDisposition('inline', $name);

            return $response;
        }

        return $disk->response($media->path, $name, [...$headers, 'Content-Type' => $media->mime_type], 'inline');
    }

    /**
     * Whether an upload is one of the accepted video types. Judged by the
     * extension its detected type maps to, because MP4 is reported as
     * video/mp4 or application/mp4.
     */
    public static function isVideo(UploadedFile $file): bool
    {
        return in_array(strtolower((string) $file->guessExtension()), (array) config('ecomap.gallery.video_mimes', ['mp4', 'mov']), true);
    }

    public static function thumbnailPath(string $path): string
    {
        return (string) preg_replace('/\.[^.\/]+$/', '', $path).'.thumb.jpg';
    }

    private function put(GalleryPost $post, string $extension, string $bytes): string
    {
        $path = sprintf('gallery/%d/%d/%s.%s', $post->municipality_id, $post->id, Str::uuid()->toString(), $extension);
        $this->putAt($path, $bytes);

        return $path;
    }

    private function putAt(string $path, string $bytes): void
    {
        Storage::disk($this->disk())->put($path, $bytes);
        $this->written[] = $this->disk().'::'.$path;
    }

    private function disk(): string
    {
        return (string) config('ecomap.gallery.disk', 'local');
    }
}
