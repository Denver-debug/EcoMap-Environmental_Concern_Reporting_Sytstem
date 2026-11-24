<?php

namespace App\Enums;

enum PointTransactionType: string
{
    case ReportVerified = 'report_verified';
    case ReportResolved = 'report_resolved';
    case ChallengeReward = 'challenge_reward';
    case EventAttendance = 'event_attendance';
    case CleanupApproved = 'cleanup_approved';
    case Adjustment = 'adjustment';
    case RewardRedeemed = 'reward_redeemed';
    case RewardRefunded = 'reward_refunded';
    case PetFood = 'pet_food';
    case PetOutfit = 'pet_outfit';

    /**
     * Spending (rewards and the eco pet) and refunds of reward spending.
     * They move the balance but are not points earned, so levels, badges,
     * and leaderboards leave them out.
     *
     * @return list<self>
     */
    public static function spending(): array
    {
        return [self::RewardRedeemed, self::RewardRefunded, self::PetFood, self::PetOutfit];
    }

    public function label(): string
    {
        return match ($this) {
            self::ReportVerified => 'Verified report',
            self::ReportResolved => 'Resolved report',
            self::ChallengeReward => 'Challenge reward',
            self::EventAttendance => 'Event attendance',
            self::CleanupApproved => 'Approved clean-up',
            self::Adjustment => 'Administrative adjustment',
            self::RewardRedeemed => 'Reward redeemed',
            self::RewardRefunded => 'Reward refund',
            self::PetFood => 'Pet food',
            self::PetOutfit => 'Pet outfit',
        };
    }
}
