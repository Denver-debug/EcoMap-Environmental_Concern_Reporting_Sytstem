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
use App\Models\EcoEvent;
use App\Models\EcoEventRegistration;
use App\Models\EnvironmentalConcern;
use App\Models\GalleryPost;
use App\Models\User;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Turns server-side records into challenge progress: verified (or
 * resolved) reports, clean-up posts MENRO approved, and eco event
 * check-ins. Each record counts at most once per challenge, and only
 * while the challenge is active.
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

        foreach ($this->activeChallenges($metrics, $concern->municipality_id, $concern->submitted_at) as $challenge) {
            if ($this->counts($challenge, $concern)) {
                $this->apply(
                    $challenge,
                    $concern->reporter,
                    $concern->barangay_id,
                    $concern->submitted_at,
                    $occurredAt,
                    ['environmental_concern_id' => $concern->id],
                    $concern->concern_category_id,
                );
            }
        }
    }

    /**
     * A clean-up post MENRO approved counts toward clean-up missions.
     */
    public function recordCleanupApproved(GalleryPost $post, CarbonInterface $occurredAt): void
    {
        $author = $post->user;

        if (! $post->earnsRewards() || ! $author->isActive()) {
            return;
        }

        foreach ($this->activeChallenges([ChallengeMetric::ApprovedCleanups], $post->municipality_id, $post->created_at ?? $occurredAt) as $challenge) {
            if ($this->inScope($challenge, $post->barangay_id)) {
                $this->apply($challenge, $author, $post->barangay_id, $post->created_at ?? $occurredAt, $occurredAt, ['gallery_post_id' => $post->id]);
            }
        }
    }

    /**
     * An eco event check-in counts toward attendance missions.
     */
    public function recordEventAttendance(EcoEvent $event, EcoEventRegistration $registration, User $attendee, CarbonInterface $occurredAt): void
    {
        if (! $attendee->isActive()) {
            return;
        }

        foreach ($this->activeChallenges([ChallengeMetric::EventsAttended], $event->municipality_id, $occurredAt) as $challenge) {
            if ($this->inScope($challenge, $registration->barangay_id)) {
                $this->apply($challenge, $attendee, $registration->barangay_id, $occurredAt, $occurredAt, ['eco_event_id' => $event->id]);
            }
        }
    }

    /**
     * Whether the report satisfies the challenge's scope and filters.
     */
    public function counts(Challenge $challenge, EnvironmentalConcern $concern): bool
    {
        if (! $this->inScope($challenge, $concern->barangay_id)) {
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

    /**
     * Active challenges counting one of the metrics, open to the
     * municipality, whose window contains the moment the record was made.
     *
     * @param  list<ChallengeMetric>  $metrics
     * @return Collection<int, Challenge>
     */
    private function activeChallenges(array $metrics, int $municipalityId, CarbonInterface $madeAt): Collection
    {
        return Challenge::query()
            ->where('status', ChallengeStatus::Active)
            ->whereIn('metric', $metrics)
            ->where(fn (Builder $scope) => $scope
                ->where('scope', ChallengeScope::Platform)
                ->orWhere('municipality_id', $municipalityId))
            ->where('starts_at', '<=', $madeAt)
            ->where('ends_at', '>=', $madeAt)
            ->with(['barangays:id', 'categories:id', 'rewardBadge'])
            ->get();
    }

    private function inScope(Challenge $challenge, ?int $barangayId): bool
    {
        return $challenge->scope !== ChallengeScope::Barangay
            || $challenge->barangays->contains('id', $barangayId);
    }

    /**
     * @param  array<string, int>  $source  the record's column: environmental_concern_id, gallery_post_id, or eco_event_id
     */
    private function apply(
        Challenge $challenge,
        User $user,
        ?int $barangayId,
        CarbonInterface $madeAt,
        CarbonInterface $occurredAt,
        array $source,
        ?int $categoryId = null,
    ): void {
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
                'barangay_id' => $barangayId ?? $user->barangay_id,
                'enrolled_at' => $occurredAt,
            ]);
        } elseif ($challenge->requires_enrollment && $madeAt->lt($participation->enrolled_at)) {
            // Records made before joining do not count.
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

        if ($challenge->metric === ChallengeMetric::DistinctCategories && $categoryId !== null) {
            $categoryCounted = ChallengeProgressEvent::query()
                ->where('challenge_participation_id', $participation->id)
                ->whereHas('concern', fn (Builder $counted) => $counted->where('concern_category_id', $categoryId))
                ->exists();

            if ($categoryCounted) {
                return;
            }
        }

        $inserted = DB::table('challenge_progress_events')->insertOrIgnore([
            'challenge_id' => $challenge->id,
            'challenge_participation_id' => $participation->id,
            'environmental_concern_id' => $source['environmental_concern_id'] ?? null,
            'gallery_post_id' => $source['gallery_post_id'] ?? null,
            'eco_event_id' => $source['eco_event_id'] ?? null,
            'user_id' => $user->id,
            'barangay_id' => $barangayId,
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
