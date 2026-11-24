<?php

namespace App\Services;

use App\Enums\PointEvent;
use App\Enums\PointTransactionType;
use App\Models\EcoPointTransaction;
use App\Models\EnvironmentalConcern;
use App\Models\GalleryPost;
use App\Models\PointRule;
use App\Models\RewardRedemption;
use App\Models\User;
use Carbon\CarbonInterface;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * The only writer of EcoPoints. Entries are immutable and keyed by the
 * source event, so retrying or replaying an event never pays twice.
 * Balances are always the sum of entries.
 */
class PointLedger
{
    public function __construct(
        private readonly BadgeEvaluator $badges,
        private readonly ActivityLogger $activity,
    ) {}

    /**
     * Points configured for an event: an active municipality rule wins, then
     * the platform rule, then the built-in default. An inactive rule pays 0.
     */
    public function pointsFor(PointEvent $event, ?int $municipalityId): int
    {
        $rules = PointRule::query()
            ->where('event', $event)
            ->where(fn ($query) => $query->whereNull('municipality_id')->when(
                $municipalityId !== null,
                fn ($scoped) => $scoped->orWhere('municipality_id', $municipalityId),
            ))
            ->get();

        $rule = $rules->firstWhere('municipality_id', $municipalityId) ?? $rules->firstWhere('municipality_id', null);

        if ($rule === null) {
            return $event->defaultPoints();
        }

        return $rule->is_active ? $rule->points : 0;
    }

    /**
     * Award the configured points for a report event to its reporter.
     */
    public function awardForConcern(EnvironmentalConcern $concern, PointEvent $event, ?CarbonInterface $at = null): ?EcoPointTransaction
    {
        $reporter = $concern->reporter;

        if (! $reporter->isActive()) {
            return null;
        }

        return $this->award(
            user: $reporter,
            points: $this->pointsFor($event, $concern->municipality_id),
            type: $event->transactionType(),
            reason: sprintf('%s · %s', $event->label(), $concern->reference),
            idempotencyKey: sprintf('concern:%d:%s', $concern->id, $event->value),
            municipalityId: $concern->municipality_id,
            concernId: $concern->id,
            at: $at,
        );
    }

    /**
     * Award the clean-up point rule for an approved clean-up post, at most
     * `ecomap.gallery.daily_rewarded_cleanups` posts per person per day.
     * Returns null when nothing is paid (MENRO's own post, daily limit, a
     * zero rule, or already credited).
     */
    public function awardForCleanup(GalleryPost $post, ?CarbonInterface $at = null): ?EcoPointTransaction
    {
        $author = $post->user;
        $at ??= now();

        if (! $post->earnsRewards() || ! $author->isActive()) {
            return null;
        }

        $rewardedToday = EcoPointTransaction::query()
            ->whereBelongsTo($author)
            ->where('type', PointTransactionType::CleanupApproved)
            ->whereBetween('created_at', [$at->startOfDay(), $at->endOfDay()])
            ->count();

        if ($rewardedToday >= (int) config('ecomap.gallery.daily_rewarded_cleanups', 3)) {
            return null;
        }

        return $this->award(
            user: $author,
            points: $this->pointsFor(PointEvent::CleanupApproved, $post->municipality_id),
            type: PointTransactionType::CleanupApproved,
            reason: 'Clean-up approved · '.$post->title,
            idempotencyKey: sprintf('gallery:%d:%s', $post->id, PointEvent::CleanupApproved->value),
            municipalityId: $post->municipality_id,
            at: $at,
            galleryPostId: $post->id,
        );
    }

    /**
     * Write one ledger entry. Returns null when the amount is zero or the
     * source event was already credited.
     */
    public function award(
        User $user,
        int $points,
        PointTransactionType $type,
        string $reason,
        string $idempotencyKey,
        ?int $municipalityId = null,
        ?int $concernId = null,
        ?int $challengeId = null,
        ?int $ecoEventId = null,
        ?User $createdBy = null,
        ?CarbonInterface $at = null,
        ?int $galleryPostId = null,
    ): ?EcoPointTransaction {
        $transaction = $this->record([
            'user_id' => $user->id,
            'municipality_id' => $municipalityId,
            'points' => $points,
            'type' => $type,
            'environmental_concern_id' => $concernId,
            'challenge_id' => $challengeId,
            'eco_event_id' => $ecoEventId,
            'gallery_post_id' => $galleryPostId,
            'reason' => $reason,
            'idempotency_key' => $idempotencyKey,
            'created_by_id' => $createdBy?->id,
            'created_at' => $at ?? now(),
        ]);

        if ($transaction === null) {
            return null;
        }

        $this->badges->evaluate($user, at: $at);

        return $transaction;
    }

    /**
     * Debit a reward's cost when a resident redeems it. The caller checks
     * the balance under a lock on the user.
     */
    public function spendOnReward(RewardRedemption $redemption): ?EcoPointTransaction
    {
        return $this->record([
            'user_id' => $redemption->user_id,
            'municipality_id' => $redemption->municipality_id,
            'points' => -$redemption->points,
            'type' => PointTransactionType::RewardRedeemed,
            'reward_redemption_id' => $redemption->id,
            'reason' => 'Redeemed · '.$redemption->reward->title,
            'idempotency_key' => sprintf('redemption:%d:spend', $redemption->id),
            'created_at' => now(),
        ]);
    }

    /**
     * Give back what a cancelled redemption cost. A refund is not points
     * earned, so it never raises a level or a leaderboard rank.
     */
    public function refundReward(RewardRedemption $redemption, ?User $createdBy = null): ?EcoPointTransaction
    {
        return $this->record([
            'user_id' => $redemption->user_id,
            'municipality_id' => $redemption->municipality_id,
            'points' => $redemption->points,
            'type' => PointTransactionType::RewardRefunded,
            'reward_redemption_id' => $redemption->id,
            'reason' => 'Refund · '.$redemption->reward->title,
            'idempotency_key' => sprintf('redemption:%d:refund', $redemption->id),
            'created_by_id' => $createdBy?->id,
            'created_at' => now(),
        ]);
    }

    /**
     * Debit EcoPoints the user spends on their pet. The caller checks the
     * balance while holding a lock on the user. Returns null when the
     * amount is zero or the key was already used.
     */
    public function spend(User $user, int $points, PointTransactionType $type, string $reason, string $idempotencyKey): ?EcoPointTransaction
    {
        return $this->record([
            'user_id' => $user->id,
            'municipality_id' => $user->municipality_id,
            'points' => -abs($points),
            'type' => $type,
            'reason' => $reason,
            'idempotency_key' => $idempotencyKey,
            'created_at' => now(),
        ]);
    }

    /**
     * Administrative correction. Recorded as a new signed entry with a reason.
     */
    public function adjust(User $user, int $points, string $reason, User $createdBy, ?int $municipalityId = null): EcoPointTransaction
    {
        $transaction = EcoPointTransaction::query()->create([
            'user_id' => $user->id,
            'municipality_id' => $municipalityId ?? $user->municipality_id,
            'points' => $points,
            'type' => PointTransactionType::Adjustment,
            'reason' => Str::limit($reason, 250, ''),
            'idempotency_key' => 'adjustment:'.Str::uuid()->toString(),
            'created_by_id' => $createdBy->id,
            'created_at' => now(),
        ]);

        $this->activity->log('points.adjusted', $transaction, [
            'user_id' => $user->id,
            'points' => $points,
            'reason' => $transaction->reason,
        ], $createdBy, $transaction->municipality_id);

        if ($points > 0) {
            $this->badges->evaluate($user);
        }

        return $transaction;
    }

    /**
     * Insert one entry once. Returns null when the amount is zero or the
     * key was already used.
     *
     * @param  array<string, mixed>  $attributes
     */
    private function record(array $attributes): ?EcoPointTransaction
    {
        if ($attributes['points'] === 0 || EcoPointTransaction::query()->where('idempotency_key', $attributes['idempotency_key'])->exists()) {
            return null;
        }

        try {
            // A savepoint keeps an outer transaction usable if a concurrent
            // request already wrote the same key.
            return DB::transaction(fn () => EcoPointTransaction::query()->create([
                ...$attributes,
                'reason' => Str::limit((string) $attributes['reason'], 250, ''),
            ]));
        } catch (UniqueConstraintViolationException) {
            return null;
        }
    }

    public function balance(User $user): int
    {
        return (int) EcoPointTransaction::query()->whereBelongsTo($user)->sum('points');
    }
}
