<?php

namespace App\Models;

use App\Enums\RewardKind;
use App\Enums\RewardRedemptionStatus;
use Carbon\CarbonImmutable;
use Database\Factories\RewardFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Scope;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * A non-monetary reward a MENRO office offers its residents in exchange
 * for EcoPoints, such as seedlings, eco-bags, or a certificate.
 *
 * @property int $id
 * @property int $municipality_id
 * @property string $title
 * @property string $description
 * @property RewardKind $kind
 * @property int $cost
 * @property int $min_level
 * @property int|null $stock
 * @property int|null $per_user_limit
 * @property string $claim_instructions
 * @property bool $is_active
 * @property CarbonImmutable|null $available_until
 * @property int|null $created_by_id
 * @property int|null $updated_by_id
 * @property CarbonImmutable|null $created_at
 * @property CarbonImmutable|null $updated_at
 * @property-read Municipality $municipality
 * @property-read User|null $createdBy
 * @property-read User|null $updatedBy
 */
#[Fillable([
    'municipality_id', 'title', 'description', 'kind', 'cost', 'min_level', 'stock', 'per_user_limit',
    'claim_instructions', 'is_active', 'available_until',
])]
class Reward extends Model
{
    /** @use HasFactory<RewardFactory> */
    use HasFactory;

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'kind' => RewardKind::class,
            'cost' => 'integer',
            'min_level' => 'integer',
            'stock' => 'integer',
            'per_user_limit' => 'integer',
            'is_active' => 'boolean',
            'available_until' => 'datetime',
        ];
    }

    /**
     * @return BelongsTo<Municipality, $this>
     */
    public function municipality(): BelongsTo
    {
        return $this->belongsTo(Municipality::class);
    }

    /**
     * @return HasMany<RewardRedemption, $this>
     */
    public function redemptions(): HasMany
    {
        return $this->hasMany(RewardRedemption::class);
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function createdBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by_id');
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function updatedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'updated_by_id');
    }

    /**
     * Rewards residents can redeem now: active and not past their end date.
     *
     * @param  Builder<self>  $query
     */
    #[Scope]
    protected function available(Builder $query): void
    {
        $query->where('is_active', true)
            ->where(fn (Builder $open) => $open->whereNull('available_until')->orWhere('available_until', '>', now()));
    }

    /**
     * Redemptions that hold a unit: pending or claimed.
     *
     * @return HasMany<RewardRedemption, $this>
     */
    public function heldRedemptions(): HasMany
    {
        return $this->redemptions()->where('status', '!=', RewardRedemptionStatus::Cancelled);
    }

    public function isAvailable(): bool
    {
        return $this->is_active && ($this->available_until === null || $this->available_until->isFuture());
    }

    /**
     * Units left, or null when the reward has no stock limit.
     */
    public function remaining(int $held): ?int
    {
        return $this->stock === null ? null : max(0, $this->stock - $held);
    }
}
