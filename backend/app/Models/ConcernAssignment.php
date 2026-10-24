<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * @property int $id
 * @property int $environmental_concern_id
 * @property int $assigned_to_id
 * @property int|null $assigned_by_id
 * @property Carbon|null $target_date
 * @property string|null $note
 * @property Carbon $assigned_at
 * @property Carbon|null $ended_at
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 * @property-read EnvironmentalConcern $concern
 * @property-read User $assignee
 * @property-read User|null $assignedBy
 */
#[Fillable(['environmental_concern_id', 'assigned_to_id', 'assigned_by_id', 'target_date', 'note', 'assigned_at', 'ended_at'])]
class ConcernAssignment extends Model
{
    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'target_date' => 'date',
            'assigned_at' => 'datetime',
            'ended_at' => 'datetime',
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
    public function assignee(): BelongsTo
    {
        return $this->belongsTo(User::class, 'assigned_to_id');
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function assignedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'assigned_by_id');
    }
}
