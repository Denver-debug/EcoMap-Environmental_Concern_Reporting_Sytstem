<?php

namespace App\Models;

use App\Enums\PointTransactionType;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Scope;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use LogicException;

/**
 * Immutable EcoPoints ledger entry. Balances are always the sum of entries;
 * corrections are recorded as new adjustment entries.
 *
 * @property int $id
 * @property int $user_id
 * @property int|null $municipality_id
 * @property int $points
 * @property PointTransactionType $type
 * @property int|null $environmental_concern_id
 * @property int|null $challenge_id
 * @property int|null $eco_event_id
 * @property int|null $gallery_post_id
 * @property int|null $reward_redemption_id
 * @property string $reason
 * @property string $idempotency_key
 * @property int|null $created_by_id
 * @property CarbonImmutable $created_at
 * @property-read User $user
 * @property-read EnvironmentalConcern|null $concern
 * @property-read Challenge|null $challenge
 * @property-read EcoEvent|null $ecoEvent
 * @property-read GalleryPost|null $galleryPost
 * @property-read RewardRedemption|null $rewardRedemption
 * @property-read User|null $createdBy
 */
#[Fillable([
    'user_id', 'municipality_id', 'points', 'type', 'environmental_concern_id', 'challenge_id', 'eco_event_id',
    'gallery_post_id', 'reward_redemption_id', 'reason', 'idempotency_key', 'created_by_id', 'created_at',
])]
class EcoPointTransaction extends Model
{
    public const UPDATED_AT = null;

    protected static function booted(): void
    {
        static::updating(fn () => throw new LogicException('Point transactions are immutable.'));
        static::deleting(fn () => throw new LogicException('Point transactions are immutable.'));
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'points' => 'integer',
            'type' => PointTransactionType::class,
            'created_at' => 'datetime',
        ];
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /**
     * @return BelongsTo<EnvironmentalConcern, $this>
     */
    public function concern(): BelongsTo
    {
        return $this->belongsTo(EnvironmentalConcern::class, 'environmental_concern_id');
    }

    /**
     * @return BelongsTo<Challenge, $this>
     */
    public function challenge(): BelongsTo
    {
        return $this->belongsTo(Challenge::class);
    }

    /**
     * @return BelongsTo<EcoEvent, $this>
     */
    public function ecoEvent(): BelongsTo
    {
        return $this->belongsTo(EcoEvent::class);
    }

    /**
     * @return BelongsTo<GalleryPost, $this>
     */
    public function galleryPost(): BelongsTo
    {
        return $this->belongsTo(GalleryPost::class);
    }

    /**
     * @return BelongsTo<RewardRedemption, $this>
     */
    public function rewardRedemption(): BelongsTo
    {
        return $this->belongsTo(RewardRedemption::class);
    }

    /**
     * Points earned: credits other than reward refunds. Spending never
     * takes them back, so levels and badges only grow.
     *
     * @param  Builder<self>  $query
     */
    #[Scope]
    protected function earned(Builder $query): void
    {
        $query->where('points', '>', 0)->where('type', '!=', PointTransactionType::RewardRefunded);
    }

    /**
     * Every entry except spending (rewards, the eco pet) and reward refunds:
     * what leaderboards rank.
     *
     * @param  Builder<self>  $query
     */
    #[Scope]
    protected function excludingSpending(Builder $query): void
    {
        $query->whereNotIn('type', PointTransactionType::spending());
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function createdBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by_id');
    }
}
