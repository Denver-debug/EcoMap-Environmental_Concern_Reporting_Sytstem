<?php

namespace App\Models;

use App\Enums\ResponseVisibility;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

/**
 * @property int $id
 * @property int $environmental_concern_id
 * @property int $responder_id
 * @property string $notes
 * @property ResponseVisibility $visibility
 * @property Carbon $responded_at
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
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
