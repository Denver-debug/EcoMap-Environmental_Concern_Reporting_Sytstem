<?php

namespace App\Services\Challenges;

use App\Enums\ChallengeStatus;
use App\Enums\GalleryPostStatus;
use App\Enums\PointTransactionType;
use App\Models\Challenge;
use App\Models\ChallengeParticipation;
use App\Models\ChallengeRevision;
use App\Models\ChallengeWinner;
use App\Models\GalleryPost;
use App\Models\User;
use App\Notifications\BarangayTrophyEarned;
use App\Notifications\ContestResult;
use App\Services\ActivityLogger;
use App\Services\BadgeEvaluator;
use App\Services\OfficeDirectory;
use App\Services\PointLedger;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Judged photo contests: once a contest has ended, a MENRO administrator
 * names the winning entries in finishing order. Results are announced
 * once and cannot be changed; each winner is rewarded once through the
 * idempotent ledger, whatever their place.
 */
class ContestService
{
    public function __construct(
        private readonly PointLedger $ledger,
        private readonly BadgeEvaluator $badges,
        private readonly OfficeDirectory $offices,
        private readonly ActivityLogger $activity,
    ) {}

    /**
     * Most winners a contest names.
     */
    public static function winnerLimit(Challenge $challenge): int
    {
        return min((int) config('ecomap.gallery.max_contest_winners', 10), $challenge->max_rewarded_participants ?? 3);
    }

    /**
     * @param  list<int>  $postIds  winning entries, first place first
     */
    public function announceWinners(Challenge $challenge, array $postIds, User $actor): Challenge
    {
        return DB::transaction(function () use ($challenge, $postIds, $actor) {
            $challenge = Challenge::query()->lockForUpdate()->with('rewardBadge')->findOrFail($challenge->id);
            $fail = fn (string $message) => throw ValidationException::withMessages(['winners' => $message]);

            if (! $challenge->isContest()) {
                $fail('Only photo contests have judged winners.');
            }

            if ($challenge->status !== ChallengeStatus::Completed) {
                $fail('End the contest before announcing the winners.');
            }

            if ($challenge->winners()->exists()) {
                $fail('The winners of this contest have already been announced.');
            }

            if ($postIds === [] || count($postIds) > self::winnerLimit($challenge)) {
                $fail(sprintf('Choose between 1 and %d winning entries.', self::winnerLimit($challenge)));
            }

            $posts = GalleryPost::query()
                ->whereKey($postIds)
                ->where('challenge_id', $challenge->id)
                ->where('status', GalleryPostStatus::Approved)
                ->with(['user', 'barangay'])
                ->get()
                ->keyBy('id');

            if ($posts->count() !== count(array_unique($postIds)) || count(array_unique($postIds)) !== count($postIds)) {
                $fail('Choose different approved entries of this contest.');
            }

            if ($posts->contains(fn (GalleryPost $post) => $post->user_id === $actor->id)) {
                $fail('You cannot judge a contest you entered. Ask another MENRO administrator.');
            }

            $winnersKey = $challenge->isBarangayContest() ? 'barangay_id' : 'user_id';

            if ($posts->pluck($winnersKey)->unique()->count() !== $posts->count()) {
                $fail($challenge->isBarangayContest() ? 'Each barangay can win only one place.' : 'Each person can win only one place.');
            }

            $now = CarbonImmutable::now();
            $results = [];

            foreach (array_values($postIds) as $index => $postId) {
                $post = $posts[$postId];
                $rank = $index + 1;

                ChallengeWinner::query()->create([
                    'challenge_id' => $challenge->id,
                    'rank' => $rank,
                    'gallery_post_id' => $post->id,
                    'user_id' => $post->user_id,
                    'barangay_id' => $challenge->isBarangayContest() ? $post->barangay_id : null,
                    'awarded_by_id' => $actor->id,
                    'awarded_at' => $now,
                ]);
                $post->forceFill(['contest_rank' => $rank])->save();

                $points = $this->reward($challenge, $post, $rank, $now);
                $results[] = ['rank' => $rank, 'gallery_post_id' => $post->id, 'user_id' => $post->user_id, 'barangay_id' => $post->barangay_id, 'points' => $points];

                $post->user->notify(new ContestResult($challenge, $rank, $points));

                if ($challenge->isBarangayContest() && $post->barangay !== null) {
                    $this->offices->barangayOfficials([$post->barangay->id])
                        ->reject(fn (User $official) => $official->id === $post->user_id)
                        ->each(fn (User $official) => $official->notify(new BarangayTrophyEarned($challenge, $post->barangay, $rank)));
                }
            }

            $winners = $posts->pluck('user_id')->all();

            User::query()
                ->whereIn('id', $challenge->entries()->whereNotIn('user_id', $winners)->select('user_id'))
                ->get()
                ->each(fn (User $entrant) => $entrant->notify(new ContestResult($challenge)));

            ChallengeRevision::query()->create([
                'challenge_id' => $challenge->id,
                'rules_version' => $challenge->rules_version,
                'change_type' => 'winners_announced',
                'changed_by_id' => $actor->id,
                'changes' => null,
                'snapshot' => ['rules' => $challenge->ruleSnapshot(), 'winners' => $results, 'announced_at' => $now->toIso8601String()],
            ]);

            $this->activity->log('challenge.winners_announced', $challenge, ['winners' => array_column($results, 'gallery_post_id')], $actor);

            return $challenge;
        });
    }

    /**
     * The contest's EcoPoints and badge, once per winner.
     */
    private function reward(Challenge $challenge, GalleryPost $post, int $rank, CarbonImmutable $at): int
    {
        $user = $post->user;

        ChallengeParticipation::query()
            ->where('challenge_id', $challenge->id)
            ->where('user_id', $user->id)
            ->update(['final_rank' => $rank, 'completed_at' => $at, 'rewarded_at' => $at, 'updated_at' => $at]);

        if (! $user->isActive()) {
            return 0;
        }

        $transaction = $this->ledger->award(
            user: $user,
            points: $challenge->reward_points,
            type: PointTransactionType::ChallengeReward,
            reason: sprintf('Contest %s place · %s', ContestResult::ordinal($rank), $challenge->title),
            idempotencyKey: sprintf('challenge:%d:user:%d', $challenge->id, $user->id),
            municipalityId: $challenge->municipality_id ?? $post->municipality_id,
            challengeId: $challenge->id,
            at: $at,
            galleryPostId: $post->id,
        );

        if ($challenge->rewardBadge !== null && $challenge->rewardBadge->is_active) {
            $this->badges->award($user, $challenge->rewardBadge, $challenge->id, $at);
        }

        $this->badges->evaluate($user, $at);

        return $transaction->points ?? 0;
    }
}
