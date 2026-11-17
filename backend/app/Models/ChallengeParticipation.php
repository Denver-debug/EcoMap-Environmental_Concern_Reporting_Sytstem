<?php

namespace App\Models;

use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * @property int $id
 * @property int $challenge_id
 * @property int $user_id
 * @property int|null $barangay_id
 * @property CarbonImmutable $enrolled_at
 * @property int $progress
 * @property CarbonImmutable|null $completed_at
 * @property CarbonImmutable|null $rewarded_at
 * @property int|null $final_rank
 * @property CarbonImmutable|null $created_at
 * @property CarbonImmutable|null $updated_at
 * @property-read Challenge $challenge
 * @property-read User $user
 * @property-read Barangay|null $barangay
 */
#[Fillable(['challenge_id', 'user_id', 'barangay_id', 'enrolled_at'])]
class ChallengeParticipation extends Model
{
    /**
     * @var array<string, mixed>
     */
    protected $attributes = [
        'progress' => 0,
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'enrolled_at' => 'datetime',
            'progress' => 'integer',
            'completed_at' => 'datetime',
            'rewarded_at' => 'datetime',
            'final_rank' => 'integer',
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
     * @return BelongsTo<User, $this>
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /**
     * @return BelongsTo<Barangay, $this>
     */
    public function barangay(): BelongsTo
    {
        return $this->belongsTo(Barangay::class);
    }

    /**
     * @return HasMany<ChallengeProgressEvent, $this>
     */
    public function events(): HasMany
    {
        return $this->hasMany(ChallengeProgressEvent::class);
    }
}
