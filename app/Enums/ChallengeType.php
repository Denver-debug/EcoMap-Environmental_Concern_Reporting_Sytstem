<?php

namespace App\Enums;

enum ChallengeType: string
{
    case VerifiedReporting = 'verified_reporting';
    case CommunityParticipation = 'community_participation';
    case BarangayEco = 'barangay_eco';
    case TimeBoundMission = 'time_bound_mission';
    case PhotoContest = 'photo_contest';
    case Custom = 'custom';

    public function label(): string
    {
        return match ($this) {
            self::VerifiedReporting => 'Verified Reporting Challenge',
            self::CommunityParticipation => 'Community Participation Challenge',
            self::BarangayEco => 'Barangay Eco Challenge',
            self::TimeBoundMission => 'Time-Bound Mission',
            self::PhotoContest => 'Photo Contest',
            self::Custom => 'Custom Challenge',
        };
    }

    public function description(): string
    {
        return match ($this) {
            self::VerifiedReporting => 'Encourages eligible reports that MENRO personnel verify.',
            self::CommunityParticipation => 'Encourages meaningful participation, such as reports with supporting evidence.',
            self::BarangayEco => 'Compares eligible participation among barangays.',
            self::TimeBoundMission => 'Complete a participation goal within a scheduled period.',
            self::PhotoContest => 'Residents or barangays submit photos, such as the cleanest spot in their area; MENRO picks the winners.',
            self::Custom => 'Combine a supported metric, filters, and scoring without code changes.',
        };
    }

    /**
     * Sensible defaults the management form starts from.
     *
     * @return array{metric: ChallengeMetric, scoring_method: ScoringMethod}
     */
    public function defaults(): array
    {
        return match ($this) {
            self::VerifiedReporting => ['metric' => ChallengeMetric::VerifiedReports, 'scoring_method' => ScoringMethod::GoalCompletion],
            self::CommunityParticipation => ['metric' => ChallengeMetric::VerifiedReportsWithEvidence, 'scoring_method' => ScoringMethod::GoalCompletion],
            self::BarangayEco => ['metric' => ChallengeMetric::VerifiedReports, 'scoring_method' => ScoringMethod::RankedBarangay],
            self::TimeBoundMission => ['metric' => ChallengeMetric::VerifiedReports, 'scoring_method' => ScoringMethod::GoalCompletion],
            self::PhotoContest => ['metric' => ChallengeMetric::ContestEntries, 'scoring_method' => ScoringMethod::Judged],
            self::Custom => ['metric' => ChallengeMetric::DistinctCategories, 'scoring_method' => ScoringMethod::GoalCompletion],
        };
    }
}
