<?php

namespace App\Models;

use App\Enums\RewardRedemptionStatus;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Str;

/**
 * A resident's redeemed reward. The points are spent when it is created;
 * MENRO staff scan the claim code when they hand the reward over, and a
 * cancellation refunds the points.
 *
 * @property int $id
 * @property int $reward_id
 * @property int $user_id
 * @property int $municipality_id
 * @property int $points
 * @property string $claim_code
 * @property RewardRedemptionStatus $status
 * @property CarbonImmutable|null $claimed_at
 * @property int|null $claimed_by_id
 * @property CarbonImmutable|null $cancelled_at
 * @property int|null $cancelled_by_id
 * @property string|null $cancellation_reason
 * @property CarbonImmutable|null $created_at
 * @property CarbonImmutable|null $updated_at
 * @property-read Reward $reward
 * @property-read User $user
 * @property-read User|null $claimedBy
 * @property-read User|null $cancelledBy
 */
#[Fillable(['reward_id', 'user_id', 'municipality_id', 'points', 'claim_code'])]
class RewardRedemption extends Model
{
    /**
     * No 0/O or 1/I, so a code read aloud or typed from a screen is unambiguous.
     */
    private const CODE_ALPHABET = 'ABCDEFGHJKLMNPQRSTUVWXYZ23456789';

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'points' => 'integer',
            'status' => RewardRedemptionStatus::class,
            'claimed_at' => 'datetime',
            'cancelled_at' => 'datetime',
        ];
    }

    /**
     * @return BelongsTo<Reward, $this>
     */
    public function reward(): BelongsTo
    {
        return $this->belongsTo(Reward::class);
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function claimedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'claimed_by_id');
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function cancelledBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'cancelled_by_id');
    }

    public static function newClaimCode(): string
    {
        $alphabet = self::CODE_ALPHABET;

        do {
            $code = '';

            for ($i = 0; $i < 8; $i++) {
                $code .= $alphabet[random_int(0, strlen($alphabet) - 1)];
            }
        } while (self::query()->where('claim_code', $code)->exists());

        return $code;
    }

    /**
     * The code inside whatever was scanned or typed: "ecomap:reward:K7QM-4D2P",
     * "k7qm 4d2p", and "K7QM4D2P" all give K7QM4D2P.
     */
    public static function normalizeClaimCode(string $input): string
    {
        $code = Str::afterLast(trim($input), ':');

        return Str::upper((string) preg_replace('/[^A-Za-z0-9]/', '', $code));
    }
}
