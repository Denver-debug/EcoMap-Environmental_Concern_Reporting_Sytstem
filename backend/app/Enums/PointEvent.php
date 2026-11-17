<?php

namespace App\Enums;

/**
 * Report events that can earn EcoPoints through configurable point rules.
 * Submission is intentionally absent: points are never awarded for an
 * unverified report.
 */
enum PointEvent: string
{
    case ReportVerified = 'report_verified';
    case ReportResolved = 'report_resolved';

    public function label(): string
    {
        return match ($this) {
            self::ReportVerified => 'Report verified by MENRO',
            self::ReportResolved => 'Report resolved by MENRO',
        };
    }

    public function transactionType(): PointTransactionType
    {
        return match ($this) {
            self::ReportVerified => PointTransactionType::ReportVerified,
            self::ReportResolved => PointTransactionType::ReportResolved,
        };
    }

    public function defaultPoints(): int
    {
        return match ($this) {
            self::ReportVerified => (int) config('ecomap.points.report_verified', 25),
            self::ReportResolved => 0,
        };
    }
}
