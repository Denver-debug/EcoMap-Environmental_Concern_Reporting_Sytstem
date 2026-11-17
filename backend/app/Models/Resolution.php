<?php

namespace App\Models;

use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * @property int $id
 * @property int $environmental_concern_id
 * @property int $resolved_by_id
 * @property string $description
 * @property CarbonImmutable $resolved_at
 * @property CarbonImmutable|null $superseded_at
 * @property CarbonImmutable|null $created_at
 * @property CarbonImmutable|null $updated_at
 * @property-read EnvironmentalConcern $concern
 * @property-read User $resolvedBy
 * @property-read Collection<int, ConcernEvidence> $evidence
 */
#[Fillable(['environmental_concern_id', 'resolved_by_id', 'description', 'resolved_at', 'superseded_at'])]
class Resolution extends Model
{
    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'resolved_at' => 'datetime',
            'superseded_at' => 'datetime',
        ];
    }

    /**
     * Until when the reporter may say the concern persists.
     */
    public function followUpDeadline(): CarbonImmutable
    {
        return $this->resolved_at->addDays((int) config('ecomap.follow_up_days', 14));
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
    public function resolvedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'resolved_by_id');
    }

    /**
     * @return HasMany<ConcernEvidence, $this>
     */
    public function evidence(): HasMany
    {
        return $this->hasMany(ConcernEvidence::class);
    }
}
