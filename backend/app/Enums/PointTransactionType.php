<?php

namespace App\Enums;

enum PointTransactionType: string
{
    case ReportVerified = 'report_verified';
    case ReportResolved = 'report_resolved';
    case ChallengeReward = 'challenge_reward';
    case Adjustment = 'adjustment';

    public function label(): string
    {
        return match ($this) {
            self::ReportVerified => 'Verified report',
            self::ReportResolved => 'Resolved report',
            self::ChallengeReward => 'Challenge reward',
            self::Adjustment => 'Administrative adjustment',
        };
    }
}
