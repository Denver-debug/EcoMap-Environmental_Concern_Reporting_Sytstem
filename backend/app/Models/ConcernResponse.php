<?php

namespace App\Models;

use App\Enums\ResponseVisibility;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * @property int $id
 * @property int $environmental_concern_id
 * @property int $responder_id
 * @property string $notes
 * @property ResponseVisibility $visibility
 * @property CarbonImmutable $responded_at
 * @property CarbonImmutable|null $created_at
 * @property CarbonImmutable|null $updated_at
 * @property-read EnvironmentalConcern $concern
 * @property-read User $responder
 * @property-read Collection<int, ConcernEvidence> $evidence
 */
#[Fillable(['environmental_concern_id', 'responder_id', 'notes', 'visibility', 'responded_at'])]
class ConcernResponse extends Model
{
    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'visibility' => ResponseVisibility::class,
            'responded_at' => 'datetime',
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
    public function responder(): BelongsTo
    {
        return $this->belongsTo(User::class, 'responder_id');
    }

    /**
     * @return HasMany<ConcernEvidence, $this>
     */
    public function evidence(): HasMany
    {
        return $this->hasMany(ConcernEvidence::class);
    }
}
