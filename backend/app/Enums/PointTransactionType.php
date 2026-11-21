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

    public function label(): string
    {
        return match ($this) {
            self::ReportVerified => 'Verified report',
            self::ReportResolved => 'Resolved report',
            self::ChallengeReward => 'Challenge reward',
            self::EventAttendance => 'Event attendance',
            self::CleanupApproved => 'Approved clean-up',
            self::Adjustment => 'Administrative adjustment',
        };
    }
}
