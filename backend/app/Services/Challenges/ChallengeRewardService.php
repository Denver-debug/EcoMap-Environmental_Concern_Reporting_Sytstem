<?php

namespace App\Services\Challenges;

use App\Enums\ChallengeType;
use App\Enums\PointTransactionType;
use App\Enums\ScoringMethod;
use App\Models\Barangay;
use App\Models\Challenge;
use App\Models\ChallengeParticipation;
use App\Models\ChallengeProgressEvent;
use App\Models\ChallengeRevision;
use App\Models\ChallengeWinner;
use App\Notifications\BarangayTrophyEarned;
use App\Notifications\ChallengeRewardEarned;
use App\Services\BadgeEvaluator;
use App\Services\OfficeDirectory;
use App\Services\PointLedger;
use Carbon\CarbonInterface;
use Illuminate\Support\Facades\DB;

/**
 * Issues challenge rewards exactly once per participant and freezes the
 * results of completed challenges.
 */
class ChallengeRewardService
{
    /**
     * Barangay podium places recorded when a barangay challenge ends.
     */
    private const PODIUM_PLACES = 3;

    public function __construct(
        private readonly PointLedger $ledger,
        private readonly BadgeEvaluator $badges,
        private readonly OfficeDirectory $offices,
    ) {}

    /**
     * Reward a participant who met the challenge's conditions. Returns false
     * when already rewarded or the reward limit is reached.
     */
    public function reward(Challenge $challenge, ChallengeParticipation $participation, CarbonInterface $at): bool
    {
        $participation = ChallengeParticipation::query()->lockForUpdate()->findOrFail($participation->id);

        if ($participation->rewarded_at !== null) {
            return false;
        }

        if ($challenge->max_rewarded_participants !== null
            && $challenge->participations()->whereNotNull('rewarded_at')->count() >= $challenge->max_rewarded_participants) {
            return false;
        }

        $participation->forceFill(['rewarded_at' => $at])->save();
        $user = $participation->user;

        $this->ledger->award(
            user: $user,
            points: $challenge->reward_points,
            type: PointTransactionType::ChallengeReward,
            reason: 'Challenge reward · '.$challenge->title,
            idempotencyKey: sprintf('challenge:%d:user:%d', $challenge->id, $user->id),
            municipalityId: $challenge->municipality_id ?? $user->municipality_id,
            challengeId: $challenge->id,
            at: $at,
        );

        if ($challenge->rewardBadge !== null && $challenge->rewardBadge->is_active) {
            $this->badges->award($user, $challenge->rewardBadge, $challenge->id, $at);
        }

        $this->badges->evaluate($user, $at);
        $user->notify(new ChallengeRewardEarned($challenge, $challenge->reward_points));

        return true;
    }

    /**
     * Rank participants, issue end-of-challenge rewards for ranked scoring,
     * record the barangay podium of barangay challenges, and store an
     * immutable snapshot of the configuration and standings. Safe to call
     * more than once: rewards and podium places are idempotent and the
     * snapshot is written only once. Judged photo contests are ranked when
     * MENRO announces the winners instead.
     */
    public function finalize(Challenge $challenge, CarbonInterface $at, ?int $actorId = null): void
    {
        $participations = $challenge->participations()
            ->where('progress', '>', 0)
            ->orderByDesc('progress')
            ->orderBy('updated_at')
            ->orderBy('id')
            ->get();

        if ($challenge->scoring_method !== ScoringMethod::Judged) {
            foreach ($participations->values() as $index => $participation) {
                $participation->forceFill(['final_rank' => $index + 1])->save();
            }
        }

        $qualifying = $participations->filter(fn (ChallengeParticipation $participation) => $participation->progress >= $challenge->target_value);

        if ($challenge->scoring_method === ScoringMethod::RankedIndividual) {
            $winners = $qualifying->take($challenge->max_rewarded_participants ?? 3);

            foreach ($winners as $participation) {
                if ($participation->completed_at === null) {
                    $participation->forceFill(['completed_at' => $at])->save();
                }

                $this->reward($challenge, $participation, $at);
            }
        }

        $barangayStandings = $this->barangayStandings($challenge);

        if ($challenge->scoring_method === ScoringMethod::RankedBarangay && $barangayStandings !== []) {
            $top = $barangayStandings[0]['total'];
            $winningBarangays = array_column(array_filter($barangayStandings, fn (array $row) => $row['total'] === $top), 'barangay_id');

            $contributors = $participations->filter(fn (ChallengeParticipation $participation) => ChallengeProgressEvent::query()
                ->where('challenge_participation_id', $participation->id)
                ->whereIn('barangay_id', $winningBarangays)
                ->exists());

            foreach ($contributors as $participation) {
                if ($participation->completed_at === null) {
                    $participation->forceFill(['completed_at' => $at])->save();
                }

                $this->reward($challenge, $participation, $at);
            }
        }

        if ($challenge->scoring_method === ScoringMethod::RankedBarangay || $challenge->type === ChallengeType::BarangayEco) {
            $this->recordBarangayPodium($challenge, $barangayStandings, $at);
        }

        if ($challenge->revisions()->where('change_type', 'completed')->exists()) {
            return;
        }

        $participations->load('user:id,name');

        ChallengeRevision::query()->create([
            'challenge_id' => $challenge->id,
            'rules_version' => $challenge->rules_version,
            'change_type' => 'completed',
            'changed_by_id' => $actorId,
            'changes' => null,
            'snapshot' => [
                'rules' => $challenge->ruleSnapshot(),
                'completed_at' => $at->toIso8601String(),
                'participants' => $challenge->participations()->count(),
                'completed' => $challenge->participations()->whereNotNull('completed_at')->count(),
                'rewarded' => $challenge->participations()->whereNotNull('rewarded_at')->count(),
                'points_issued' => (int) $challenge->rewardTransactions()->sum('points'),
                'standings' => $participations->take(50)->map(fn (ChallengeParticipation $participation) => [
                    'rank' => $participation->final_rank,
                    'user_id' => $participation->user_id,
                    'name' => $participation->user->publicName(),
                    'progress' => $participation->progress,
                    'rewarded' => $participation->fresh()?->rewarded_at !== null,
                ])->values()->all(),
                'barangays' => $barangayStandings,
            ],
        ]);
    }

    /**
     * Trophies for the top barangays (tied totals share a place), and a
     * notice to their barangay officials the first time they are recorded.
     *
     * @param  list<array{barangay_id: int, name: string, total: int, contributors: int}>  $standings
     */
    private function recordBarangayPodium(Challenge $challenge, array $standings, CarbonInterface $at): void
    {
        $place = 0;
        $previousTotal = null;

        foreach ($standings as $index => $row) {
            if ($row['total'] !== $previousTotal) {
                $place = $index + 1;
                $previousTotal = $row['total'];
            }

            if ($place > self::PODIUM_PLACES || $row['total'] <= 0) {
                break;
            }

            $recorded = ChallengeWinner::query()->insertOrIgnore([
                'challenge_id' => $challenge->id,
                'rank' => $place,
                'barangay_id' => $row['barangay_id'],
                'awarded_at' => $at,
                'created_at' => now(),
                'updated_at' => now(),
            ]);

            $barangay = Barangay::query()->find($row['barangay_id']);

            if ($recorded > 0 && $barangay !== null) {
                foreach ($this->offices->barangayOfficials([$barangay->id]) as $official) {
                    $official->notify(new BarangayTrophyEarned($challenge, $barangay, $place));
                }
            }
        }
    }

    /**
     * @return list<array{barangay_id: int, name: string, total: int, contributors: int}>
     */
    public function barangayStandings(Challenge $challenge): array
    {
        $rows = DB::table('challenge_progress_events')
            ->join('barangays', 'barangays.id', '=', 'challenge_progress_events.barangay_id')
            ->where('challenge_progress_events.challenge_id', $challenge->id)
            ->groupBy('challenge_progress_events.barangay_id', 'barangays.name')
            ->selectRaw('challenge_progress_events.barangay_id as barangay_id, barangays.name as name, SUM(challenge_progress_events.value) as total, COUNT(DISTINCT challenge_progress_events.user_id) as contributors')
            ->orderByDesc('total')
            ->orderBy('barangays.name')
            ->get();

        $standings = [];

        foreach ($rows as $row) {
            $standings[] = [
                'barangay_id' => (int) $row->barangay_id,
                'name' => (string) $row->name,
                'total' => (int) $row->total,
                'contributors' => (int) $row->contributors,
            ];
        }

        return $standings;
    }
}
