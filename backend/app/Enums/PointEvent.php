<?php

namespace App\Enums;

/**
 * Events that earn EcoPoints through configurable point rules. Submission
 * is intentionally absent: points are never awarded for an unverified
 * report or an unreviewed clean-up post.
 */
enum PointEvent: string
{
    case ReportVerified = 'report_verified';
    case ReportResolved = 'report_resolved';
    case CleanupApproved = 'cleanup_approved';

    public function label(): string
    {
        return match ($this) {
            self::ReportVerified => 'Report verified by MENRO',
            self::ReportResolved => 'Report resolved by MENRO',
            self::CleanupApproved => 'Clean-up post approved by MENRO',
        };
    }

    public function transactionType(): PointTransactionType
    {
        return match ($this) {
            self::ReportVerified => PointTransactionType::ReportVerified,
            self::ReportResolved => PointTransactionType::ReportResolved,
            self::CleanupApproved => PointTransactionType::CleanupApproved,
        };
    }

    public function defaultPoints(): int
    {
        return match ($this) {
            self::ReportVerified => (int) config('ecomap.points.report_verified', 25),
            self::ReportResolved => 0,
            self::CleanupApproved => (int) config('ecomap.points.cleanup_approved', 10),
        };
    }
}
