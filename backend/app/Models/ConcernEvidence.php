<?php

namespace App\Models;

use App\Enums\EvidencePurpose;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Attributes\Table;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * @property int $id
 * @property int $environmental_concern_id
 * @property int $uploaded_by_id
 * @property int|null $concern_response_id
 * @property int|null $resolution_id
 * @property EvidencePurpose $purpose
 * @property string $disk
 * @property string $path
 * @property string|null $original_name
 * @property string $mime_type
 * @property int $size_bytes
 * @property int|null $width
 * @property int|null $height
 * @property CarbonImmutable|null $created_at
 * @property CarbonImmutable|null $updated_at
 * @property-read EnvironmentalConcern $concern
 * @property-read User $uploader
 * @property-read ConcernResponse|null $response
 */
#[Table('concern_evidence')]
#[Fillable([
    'environmental_concern_id', 'uploaded_by_id', 'concern_response_id', 'resolution_id', 'purpose',
    'disk', 'path', 'original_name', 'mime_type', 'size_bytes', 'width', 'height',
])]
#[Hidden(['disk', 'path'])]
class ConcernEvidence extends Model
{
    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'purpose' => EvidencePurpose::class,
            'size_bytes' => 'integer',
            'width' => 'integer',
            'height' => 'integer',
        ];
    }

    /**
     * @return BelongsTo<EnvironmentalConcern, $this>
     */
    public function concern(): BelongsTo
    {
        return $this->belongsTo(EnvironmentalConcern::class, 'environmental_concern_id');
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function uploader(): BelongsTo
    {
        return $this->belongsTo(User::class, 'uploaded_by_id');
    }

    /**
     * @return BelongsTo<ConcernResponse, $this>
     */
    public function response(): BelongsTo
    {
        return $this->belongsTo(ConcernResponse::class, 'concern_response_id');
    }

    /**
     * @return BelongsTo<Resolution, $this>
     */
    public function resolution(): BelongsTo
    {
        return $this->belongsTo(Resolution::class);
    }
}
