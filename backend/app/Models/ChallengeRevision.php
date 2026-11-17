<?php

namespace App\Models;

use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use LogicException;

/**
 * Immutable history of challenge edits, status changes, and the final
 * completion snapshot.
 *
 * @property int $id
 * @property int $challenge_id
 * @property int $rules_version
 * @property string $change_type
 * @property int|null $changed_by_id
 * @property array<string, mixed>|null $changes
 * @property array<string, mixed> $snapshot
 * @property CarbonImmutable $created_at
 * @property-read Challenge $challenge
 * @property-read User|null $changedBy
 */
#[Fillable(['challenge_id', 'rules_version', 'change_type', 'changed_by_id', 'changes', 'snapshot'])]
class ChallengeRevision extends Model
{
    public const UPDATED_AT = null;

    protected static function booted(): void
    {
        static::updating(fn () => throw new LogicException('Challenge revisions are immutable.'));
        static::deleting(fn () => throw new LogicException('Challenge revisions are immutable.'));
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'rules_version' => 'integer',
            'changes' => 'array',
            'snapshot' => 'array',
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
     * @return BelongsTo<User, $this>
     */
    public function changedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'changed_by_id');
    }
}
