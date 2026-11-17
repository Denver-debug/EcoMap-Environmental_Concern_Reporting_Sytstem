<?php

namespace App\Models;

use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Auditable source event behind a participant's progress. Unique per
 * challenge and report, so a report never counts twice.
 *
 * @property int $id
 * @property int $challenge_id
 * @property int $challenge_participation_id
 * @property int $environmental_concern_id
 * @property int $user_id
 * @property int|null $barangay_id
 * @property int $value
 * @property CarbonImmutable $occurred_at
 * @property CarbonImmutable $created_at
 * @property-read Challenge $challenge
 * @property-read EnvironmentalConcern $concern
 */
#[Fillable(['challenge_id', 'challenge_participation_id', 'environmental_concern_id', 'user_id', 'barangay_id', 'value', 'occurred_at'])]
class ChallengeProgressEvent extends Model
{
    public const UPDATED_AT = null;

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'value' => 'integer',
            'occurred_at' => 'datetime',
            'created_at' => 'datetime',
        ];
    }

    /**
     * @return BelongsTo<Challenge, $this>
     */
    public function challenge(): BelongsTo
    {
        return $this->belongsTo(Challenge::class);
    }

    /**
     * @return BelongsTo<ChallengeParticipation, $this>
     */
    public function participation(): BelongsTo
    {
        return $this->belongsTo(ChallengeParticipation::class, 'challenge_participation_id');
    }

    /**
     * @return BelongsTo<EnvironmentalConcern, $this>
     */
    public function concern(): BelongsTo
    {
        return $this->belongsTo(EnvironmentalConcern::class, 'environmental_concern_id');
    }
}
