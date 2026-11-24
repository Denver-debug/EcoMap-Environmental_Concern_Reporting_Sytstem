<?php

namespace App\Enums;

/**
 * Pending (points spent, waiting to be collected) → Claimed, or
 * Pending → Cancelled (points refunded).
 */
enum RewardRedemptionStatus: string
{
    case Pending = 'pending';
    case Claimed = 'claimed';
    case Cancelled = 'cancelled';

    public function label(): string
    {
        return match ($this) {
            self::Pending => 'Ready to claim',
            self::Claimed => 'Claimed',
            self::Cancelled => 'Cancelled',
        };
    }
}
