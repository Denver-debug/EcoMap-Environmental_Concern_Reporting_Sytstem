<?php

namespace App\Models;

use App\Enums\FollowUpOutcome;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * A reporter's note that a resolved concern persists. Open until MENRO
 * reopens the report or keeps it resolved with a reply.
 *
 * @property int $id
 * @property int $environmental_concern_id
 * @property int $resolution_id
 * @property int $reporter_id
 * @property string $note
 * @property CarbonImmutable|null $closed_at
 * @property int|null $closed_by_id
 * @property FollowUpOutcome|null $outcome
 * @property string|null $reply
 * @property CarbonImmutable|null $created_at
 * @property CarbonImmutable|null $updated_at
 * @property-read EnvironmentalConcern $concern
 * @property-read Resolution $resolution
 * @property-read User $reporter
 */
#[Fillable(['note'])]
class ConcernFollowUp extends Model
{
    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'closed_at' => 'datetime',
            'outcome' => FollowUpOutcome::class,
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
     * @return BelongsTo<Resolution, $this>
     */
    public function resolution(): BelongsTo
    {
        return $this->belongsTo(Resolution::class);
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function reporter(): BelongsTo
    {
        return $this->belongsTo(User::class, 'reporter_id');
    }
}
