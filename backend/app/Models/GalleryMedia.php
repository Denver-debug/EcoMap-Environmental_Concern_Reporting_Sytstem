<?php

namespace App\Models;

use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Attributes\Table;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * One photo or video of a gallery post, stored privately and streamed
 * through the API after the post's visibility check.
 *
 * @property int $id
 * @property int $gallery_post_id
 * @property string $type image or video
 * @property string $role before, after, or photo
 * @property string $disk
 * @property string $path
 * @property string|null $poster_path still frame of a video
 * @property string $mime_type
 * @property int $size_bytes
 * @property int|null $width
 * @property int|null $height
 * @property int $position
 * @property CarbonImmutable|null $created_at
 * @property CarbonImmutable|null $updated_at
 * @property-read GalleryPost $post
 */
#[Table('gallery_media')]
#[Fillable(['gallery_post_id', 'type', 'role', 'disk', 'path', 'poster_path', 'mime_type', 'size_bytes', 'width', 'height', 'position'])]
#[Hidden(['disk', 'path', 'poster_path'])]
class GalleryMedia extends Model
{
    public const IMAGE = 'image';

    public const VIDEO = 'video';

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'size_bytes' => 'integer',
            'width' => 'integer',
            'height' => 'integer',
            'position' => 'integer',
        ];
    }

    /**
     * @return BelongsTo<GalleryPost, $this>
     */
    public function post(): BelongsTo
    {
        return $this->belongsTo(GalleryPost::class, 'gallery_post_id');
    }

    public function isVideo(): bool
    {
        return $this->type === self::VIDEO;
    }
}
