<?php

namespace App\Services;

use App\Enums\BadgeCriteria;
use App\Enums\ConcernStatus;
use App\Enums\GalleryAuthorType;
use App\Enums\GalleryPostKind;
use App\Enums\GalleryPostStatus;
use App\Models\Badge;
use App\Models\ChallengeParticipation;
use App\Models\ChallengeWinner;
use App\Models\EcoEventRegistration;
use App\Models\EcoPointTransaction;
use App\Models\EnvironmentalConcern;
use App\Models\GalleryPost;
use App\Models\User;
use App\Notifications\BadgeEarned;
use Carbon\CarbonInterface;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Awards badges from server-side records using each badge's configured
 * criteria. A badge is earned at most once per user (unique constraint).
 */
class BadgeEvaluator
{
    public function __construct(private readonly ActivityLogger $activity) {}

    /**
     * Award every automatic badge the user now qualifies for.
     *
     * @return Collection<int, Badge> newly earned badges
     */
    public function evaluate(User $user, ?CarbonInterface $at = null): Collection
    {
        $pending = Badge::query()
            ->active()
            ->where('criteria_type', '!=', BadgeCriteria::Manual)
            ->whereNotIn('id', DB::table('user_badges')->where('user_id', $user->id)->select('badge_id'))
            ->get();

        if ($pending->isEmpty()) {
            return collect();
        }

        $metrics = $this->metrics($user);

        return $pending
            ->filter(fn (Badge $badge) => ($metrics[$badge->criteria_type->value] ?? 0) >= $badge->threshold)
            ->filter(fn (Badge $badge) => $this->award($user, $badge, at: $at))
            ->values();
    }

    /**
     * Progress toward each automatic badge.
     *
     * @return array<string, int>
     */
    public function metrics(User $user): array
    {
        return [
            BadgeCriteria::VerifiedReports->value => EnvironmentalConcern::query()
                ->whereBelongsTo($user, 'reporter')
                ->whereNotNull('verified_at')
                ->count(),
            BadgeCriteria::ResolvedReports->value => EnvironmentalConcern::query()
                ->whereBelongsTo($user, 'reporter')
                ->where('status', ConcernStatus::Resolved)
                ->count(),
            BadgeCriteria::PointsEarned->value => (int) EcoPointTransaction::query()
                ->whereBelongsTo($user)
                ->where('points', '>', 0)
                ->sum('points'),
            BadgeCriteria::ChallengesCompleted->value => ChallengeParticipation::query()
                ->whereBelongsTo($user)
                ->whereNotNull('completed_at')
                ->count(),
            BadgeCriteria::EventsAttended->value => EcoEventRegistration::query()
                ->whereBelongsTo($user)
                ->whereNotNull('checked_in_at')
                ->count(),
            // MENRO's own posts are published without review, so they never count.
            BadgeCriteria::CleanupsApproved->value => GalleryPost::query()
                ->whereBelongsTo($user)
                ->where('kind', GalleryPostKind::CleanUp)
                ->where('author_type', '!=', GalleryAuthorType::Menro)
                ->whereNotNull('reviewed_at')
                ->whereIn('status', [GalleryPostStatus::Approved, GalleryPostStatus::Removed])
                ->count(),
            BadgeCriteria::ContestWins->value => ChallengeWinner::query()
                ->whereBelongsTo($user)
                ->whereNotNull('gallery_post_id')
                ->count(),
        ];
    }

    /**
     * Grant a badge once. Returns false when the user already has it.
     */
    public function award(User $user, Badge $badge, ?int $challengeId = null, ?CarbonInterface $at = null): bool
    {
        $inserted = DB::table('user_badges')->insertOrIgnore([
            'user_id' => $user->id,
            'badge_id' => $badge->id,
            'challenge_id' => $challengeId,
            'earned_at' => $at ?? now(),
        ]);

        if ($inserted === 0) {
            return false;
        }

        $user->notify(new BadgeEarned($badge));
        $this->activity->log('badge.earned', $badge, ['user_id' => $user->id, 'challenge_id' => $challengeId], $user, $user->municipality_id);

        return true;
    }
}
