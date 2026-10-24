<?php

namespace App\Services\Challenges;

use App\Enums\ChallengeMetric;
use App\Enums\ChallengeScope;
use App\Enums\ChallengeStatus;
use App\Enums\ConcernStatus;
use App\Enums\EvidencePurpose;
use App\Enums\ScoringMethod;
use App\Models\Challenge;
use App\Models\ChallengeParticipation;
use App\Models\ChallengeProgressEvent;
use App\Models\EnvironmentalConcern;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;

/**
 * Turns verified (or resolved) reports into challenge progress. Progress
 * is derived only from server-side report records; a report counts at most
 * once per challenge.
 */
class ChallengeProgressService
{
    public function __construct(private readonly ChallengeRewardService $rewards) {}

    public function recordConcernEvent(EnvironmentalConcern $concern, ConcernStatus $status, CarbonInterface $occurredAt): void
    {
        $metrics = array_values(array_filter(
            ChallengeMetric::cases(),
            fn (ChallengeMetric $metric) => $metric->triggerStatus() === $status,
        ));

        if ($metrics === [] || ! $concern->reporter->isActive()) {
            return;
        }

        $challenges = Challenge::query()
            ->where('status', ChallengeStatus::Active)
            ->whereIn('metric', $metrics)
            ->where(fn (Builder $scope) => $scope
                ->where('scope', ChallengeScope::Platform)
                ->orWhere('municipality_id', $concern->municipality_id))
            ->where('starts_at', '<=', $concern->submitted_at)
            ->where('ends_at', '>=', $concern->submitted_at)
            ->with(['barangays:id', 'categories:id', 'rewardBadge'])
            ->get();

        foreach ($challenges as $challenge) {
            if ($this->counts($challenge, $concern)) {
                $this->apply($challenge, $concern, $occurredAt);
            }
        }
    }

    /**
     * Whether the report satisfies the challenge's scope and filters.
     */
    public function counts(Challenge $challenge, EnvironmentalConcern $concern): bool
    {
        if ($challenge->scope === ChallengeScope::Barangay
            && ! $challenge->barangays->contains('id', $concern->barangay_id)) {
            return false;
        }

        if ($challenge->categories->isNotEmpty()
            && ! $challenge->categories->contains('id', $concern->concern_category_id)) {
            return false;
        }

        if ($challenge->metric === ChallengeMetric::VerifiedReportsWithEvidence
            && ! $concern->evidence()->where('purpose', EvidencePurpose::Report)->exists()) {
            return false;
        }

        return true;
    }

    private function apply(Challenge $challenge, EnvironmentalConcern $concern, CarbonInterface $occurredAt): void
    {
        $user = $concern->reporter;

        $participation = ChallengeParticipation::query()
            ->where('challenge_id', $challenge->id)
            ->where('user_id', $user->id)
            ->lockForUpdate()
            ->first();

        if ($participation === null) {
            if ($challenge->requires_enrollment) {
                return;
            }

            $participation = ChallengeParticipation::query()->create([
                'challenge_id' => $challenge->id,
                'user_id' => $user->id,
                'barangay_id' => $concern->barangay_id ?? $user->barangay_id,
                'enrolled_at' => $occurredAt,
            ]);
        } elseif ($challenge->requires_enrollment && $concern->submitted_at->lt($participation->enrolled_at)) {
            // Reports submitted before joining do not count.
            return;
        }

        if ($challenge->per_user_daily_cap !== null) {
            $countedToday = ChallengeProgressEvent::query()
                ->where('challenge_participation_id', $participation->id)
                ->whereBetween('occurred_at', [$occurredAt->startOfDay(), $occurredAt->endOfDay()])
                ->count();

            if ($countedToday >= $challenge->per_user_daily_cap) {
                return;
            }
        }

        if ($challenge->metric === ChallengeMetric::DistinctCategories) {
            $categoryCounted = ChallengeProgressEvent::query()
                ->where('challenge_participation_id', $participation->id)
                ->whereHas('concern', fn (Builder $counted) => $counted->where('concern_category_id', $concern->concern_category_id))
                ->exists();

            if ($categoryCounted) {
                return;
            }
        }

        $inserted = DB::table('challenge_progress_events')->insertOrIgnore([
            'challenge_id' => $challenge->id,
            'challenge_participation_id' => $participation->id,
            'environmental_concern_id' => $concern->id,
            'user_id' => $user->id,
            'barangay_id' => $concern->barangay_id,
            'value' => 1,
            'occurred_at' => $occurredAt,
            'created_at' => now(),
        ]);

        if ($inserted === 0) {
            return;
        }

        $participation->forceFill([
            'progress' => $participation->progress + 1,
            'updated_at' => $occurredAt,
        ])->save();

        if ($challenge->scoring_method === ScoringMethod::GoalCompletion
            && $participation->completed_at === null
            && $participation->progress >= $challenge->target_value) {
            $participation->forceFill(['completed_at' => $occurredAt])->save();
            $this->rewards->reward($challenge, $participation, $occurredAt);
        }
    }
}
