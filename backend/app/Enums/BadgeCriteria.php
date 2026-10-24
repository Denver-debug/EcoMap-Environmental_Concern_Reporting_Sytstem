<?php

namespace App\Enums;

enum BadgeCriteria: string
{
    case VerifiedReports = 'verified_reports';
    case ResolvedReports = 'resolved_reports';
    case PointsEarned = 'points_earned';
    case ChallengesCompleted = 'challenges_completed';
    // Awarded only as a challenge reward, never automatically.
    case Manual = 'manual';

    public function label(): string
    {
        return match ($this) {
            self::VerifiedReports => 'Verified reports submitted',
            self::ResolvedReports => 'Reports that reached resolution',
            self::PointsEarned => 'EcoPoints earned',
            self::ChallengesCompleted => 'Challenges completed',
            self::Manual => 'Challenge reward only',
        };
    }
}
