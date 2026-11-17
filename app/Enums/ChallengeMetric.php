<?php

namespace App\Enums;

/**
 * The predefined, server-calculated measures a challenge can count. Custom
 * challenges combine one of these with filters instead of executable rules.
 */
enum ChallengeMetric: string
{
    case VerifiedReports = 'verified_reports';
    case VerifiedReportsWithEvidence = 'verified_reports_with_evidence';
    case ResolvedReports = 'resolved_reports';
    case DistinctCategories = 'distinct_categories';

    public function label(): string
    {
        return match ($this) {
            self::VerifiedReports => 'Verified reports',
            self::VerifiedReportsWithEvidence => 'Verified reports with photo evidence',
            self::ResolvedReports => 'Reports resolved by MENRO',
            self::DistinctCategories => 'Different concern categories verified',
        };
    }

    /**
     * The report status whose arrival produces a progress event.
     */
    public function triggerStatus(): ConcernStatus
    {
        return match ($this) {
            self::ResolvedReports => ConcernStatus::Resolved,
            default => ConcernStatus::Verified,
        };
    }
}
