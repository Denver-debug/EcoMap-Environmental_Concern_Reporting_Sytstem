<?php

namespace App\Enums;

/**
 * The predefined, server-calculated measures a challenge can count. Custom
 * challenges combine one of these with filters instead of executable rules.
 * Each metric is fed by one kind of record: MENRO-verified reports,
 * MENRO-approved clean-up posts, eco event check-ins, or contest entries.
 */
enum ChallengeMetric: string
{
    case VerifiedReports = 'verified_reports';
    case VerifiedReportsWithEvidence = 'verified_reports_with_evidence';
    case ResolvedReports = 'resolved_reports';
    case DistinctCategories = 'distinct_categories';
    case ApprovedCleanups = 'approved_cleanups';
    case EventsAttended = 'events_attended';
    case ContestEntries = 'contest_entries';

    public function label(): string
    {
        return match ($this) {
            self::VerifiedReports => 'Verified reports',
            self::VerifiedReportsWithEvidence => 'Verified reports with photo evidence',
            self::ResolvedReports => 'Reports resolved by MENRO',
            self::DistinctCategories => 'Different concern categories verified',
            self::ApprovedCleanups => 'Clean-up posts approved by MENRO',
            self::EventsAttended => 'Eco events attended',
            self::ContestEntries => 'Approved contest entries',
        };
    }

    /**
     * Which records feed this metric: concern, clean_up, event, or contest.
     */
    public function source(): string
    {
        return match ($this) {
            self::ApprovedCleanups => 'clean_up',
            self::EventsAttended => 'event',
            self::ContestEntries => 'contest',
            default => 'concern',
        };
    }

    public function countsReports(): bool
    {
        return $this->source() === 'concern';
    }

    /**
     * The report status whose arrival produces a progress event; null for
     * metrics that do not count reports.
     */
    public function triggerStatus(): ?ConcernStatus
    {
        return match ($this) {
            self::ResolvedReports => ConcernStatus::Resolved,
            self::VerifiedReports, self::VerifiedReportsWithEvidence, self::DistinctCategories => ConcernStatus::Verified,
            default => null,
        };
    }
}
