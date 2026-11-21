<?php

namespace App\Services;

use App\Enums\RewardRedemptionStatus;
use App\Models\EcoPointTransaction;
use App\Models\Reward;
use App\Models\RewardRedemption;
use App\Models\User;
use App\Notifications\RewardClaimed;
use App\Notifications\RewardRedemptionCancelled;
use App\Support\EcoLevel;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * The rewards catalog and redemptions. Redeeming spends the points at
 * once (under a lock on the resident, so a balance is never spent twice);
 * MENRO staff hand the reward over by scanning the claim code, and a
 * redemption cancelled before that is refunded in full.
 */
class RewardService
{
    public function __construct(
        private readonly PointLedger $ledger,
        private readonly ActivityLogger $activity,
    ) {}

    /**
     * @param  array<string, mixed>  $attributes
     */
    public function create(array $attributes, User $actor): Reward
    {
        $reward = new Reward($attributes);
        $reward->forceFill(['created_by_id' => $actor->id, 'updated_by_id' => $actor->id])->save();

        $this->activity->log('reward.created', $reward, ['title' => $reward->title, 'cost' => $reward->cost], $actor, $reward->municipality_id);

        return $reward;
    }

    /**
     * Price and level changes apply to future redemptions only: each
     * redemption keeps the cost it was redeemed for.
     *
     * @param  array<string, mixed>  $attributes
     */
    public function update(Reward $reward, array $attributes, User $actor): Reward
    {
        return DB::transaction(function () use ($reward, $attributes, $actor) {
            $reward = Reward::query()->lockForUpdate()->findOrFail($reward->id);
            $reward->fill($attributes);

            if ($reward->isDirty('municipality_id')) {
                throw ValidationException::withMessages(['municipality_id' => 'A reward cannot move to another municipality.']);
            }

            $held = $reward->heldRedemptions()->count();

            if ($reward->stock !== null && $reward->stock < $held) {
                throw ValidationException::withMessages(['stock' => sprintf('%d already redeemed. Stock cannot go below that.', $held)]);
            }

            $dirty = array_keys($reward->getDirty());

            if ($dirty === []) {
                return $reward;
            }

            $reward->forceFill(['updated_by_id' => $actor->id])->save();
            $this->activity->log('reward.updated', $reward, ['fields' => $dirty], $actor, $reward->municipality_id);

            return $reward;
        });
    }

    /**
     * Why the resident cannot redeem the reward right now, or null when they
     * can. $held is the reward's held redemptions, $mine the resident's.
     */
    public function refusal(Reward $reward, User $user, int $balance, int $level, int $held, int $mine): ?string
    {
        return match (true) {
            ! $reward->isAvailable() => 'This reward is no longer available.',
            $reward->remaining($held) === 0 => 'This reward is out of stock.',
            $reward->per_user_limit !== null && $mine >= $reward->per_user_limit => $reward->per_user_limit === 1
                ? 'You have already redeemed this reward.'
                : sprintf('You can redeem this reward %d times.', $reward->per_user_limit),
            $level < $reward->min_level => sprintf('Reach level %d · %s to unlock this reward.', $reward->min_level, EcoLevel::LEVELS[$reward->min_level - 1]['name']),
            $balance < $reward->cost => sprintf('You need %d more EcoPoints.', $reward->cost - $balance),
            default => null,
        };
    }

    /**
     * The resident's eco level number, from points earned (never spent).
     */
    public function levelOf(User $user): int
    {
        return EcoLevel::for((int) EcoPointTransaction::query()->whereBelongsTo($user)->earned()->sum('points'))['level'];
    }

    public function redeem(Reward $reward, User $user): RewardRedemption
    {
        return DB::transaction(function () use ($reward, $user) {
            // Lock order: resident, then reward. The resident lock serializes
            // spending from one balance; the reward lock keeps stock exact.
            User::query()->lockForUpdate()->findOrFail($user->id);
            $reward = Reward::query()->lockForUpdate()->findOrFail($reward->id);

            if (! $user->isActive()) {
                throw ValidationException::withMessages(['reward' => 'This account is suspended.']);
            }

            $refusal = $this->refusal(
                $reward,
                $user,
                balance: $this->ledger->balance($user),
                level: $this->levelOf($user),
                held: $reward->heldRedemptions()->count(),
                mine: $reward->heldRedemptions()->whereBelongsTo($user)->count(),
            );

            if ($refusal !== null) {
                throw ValidationException::withMessages(['reward' => $refusal]);
            }

            $redemption = new RewardRedemption([
                'reward_id' => $reward->id,
                'user_id' => $user->id,
                'municipality_id' => $reward->municipality_id,
                'points' => $reward->cost,
                'claim_code' => RewardRedemption::newClaimCode(),
            ]);
            $redemption->forceFill(['status' => RewardRedemptionStatus::Pending])->save();
            $redemption->setRelation('reward', $reward);

            $this->ledger->spendOnReward($redemption);
            $this->activity->log('reward.redeemed', $redemption, ['reward_id' => $reward->id, 'points' => $reward->cost], $user, $reward->municipality_id);

            return $redemption;
        });
    }

    /**
     * Hand the reward over. Claiming a redemption already claimed changes
     * nothing and reports it.
     *
     * @return array{redemption: RewardRedemption, already_claimed: bool}
     */
    public function claim(RewardRedemption $redemption, User $staff): array
    {
        return DB::transaction(function () use ($redemption, $staff) {
            $redemption = RewardRedemption::query()->lockForUpdate()->with(['reward', 'user'])->findOrFail($redemption->id);

            if ($redemption->status === RewardRedemptionStatus::Claimed) {
                return ['redemption' => $redemption, 'already_claimed' => true];
            }

            if ($redemption->status === RewardRedemptionStatus::Cancelled) {
                throw ValidationException::withMessages(['code' => 'This redemption was cancelled and its points refunded.']);
            }

            if ($redemption->user_id === $staff->id) {
                throw ValidationException::withMessages(['code' => 'Ask another MENRO staff member to hand over your reward.']);
            }

            $redemption->forceFill([
                'status' => RewardRedemptionStatus::Claimed,
                'claimed_at' => now(),
                'claimed_by_id' => $staff->id,
            ])->save();

            $this->activity->log('reward.claimed', $redemption, ['user_id' => $redemption->user_id, 'reward_id' => $redemption->reward_id], $staff, $redemption->municipality_id);
            $redemption->user->notify(new RewardClaimed($redemption));

            return ['redemption' => $redemption, 'already_claimed' => false];
        });
    }

    /**
     * Cancel a redemption that has not been collected and refund its points.
     * The resident cancels their own; MENRO administrators give a reason,
     * which the resident is told.
     */
    public function cancel(RewardRedemption $redemption, User $actor, ?string $reason = null): RewardRedemption
    {
        return DB::transaction(function () use ($redemption, $actor, $reason) {
            $redemption = RewardRedemption::query()->lockForUpdate()->with(['reward', 'user'])->findOrFail($redemption->id);
            $byResident = $actor->id === $redemption->user_id;

            if ($redemption->status !== RewardRedemptionStatus::Pending) {
                throw ValidationException::withMessages(['redemption' => $redemption->status === RewardRedemptionStatus::Claimed
                    ? 'This reward was already handed over.'
                    : 'This redemption is already cancelled.']);
            }

            if (! $byResident && blank($reason)) {
                throw ValidationException::withMessages(['reason' => 'Tell the resident why the redemption is cancelled.']);
            }

            $redemption->forceFill([
                'status' => RewardRedemptionStatus::Cancelled,
                'cancelled_at' => now(),
                'cancelled_by_id' => $actor->id,
                'cancellation_reason' => $byResident ? null : $reason,
            ])->save();

            $this->ledger->refundReward($redemption, $byResident ? null : $actor);
            $this->activity->log('reward.cancelled', $redemption, ['by_resident' => $byResident, 'reason' => $reason, 'points' => $redemption->points], $actor, $redemption->municipality_id);

            if (! $byResident) {
                $redemption->user->notify(new RewardRedemptionCancelled($redemption));
            }

            return $redemption;
        });
    }
}
