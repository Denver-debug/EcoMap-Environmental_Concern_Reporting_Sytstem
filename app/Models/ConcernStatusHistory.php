<?php

namespace App\Models;

use App\Enums\ConcernStatus;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use LogicException;

/**
 * Append-only record of every status transition.
 *
 * @property int $id
 * @property int $environmental_concern_id
 * @property ConcernStatus|null $from_status
 * @property ConcernStatus $to_status
 * @property int|null $changed_by_id
 * @property string|null $note
 * @property string|null $internal_note
 * @property CarbonImmutable $created_at
 * @property-read EnvironmentalConcern $concern
 * @property-read User|null $changedBy
 */
#[Fillable(['environmental_concern_id', 'from_status', 'to_status', 'changed_by_id', 'note', 'internal_note', 'created_at'])]
class ConcernStatusHistory extends Model
{
    public const UPDATED_AT = null;

    protected static function booted(): void
    {
        static::updating(fn () => throw new LogicException('Status history is append-only.'));
        static::deleting(fn () => throw new LogicException('Status history is append-only.'));
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'from_status' => ConcernStatus::class,
            'to_status' => ConcernStatus::class,
            'created_at' => 'datetime',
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
    public function changedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'changed_by_id');
    }
}
