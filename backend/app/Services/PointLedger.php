<?php

namespace App\Services;

use App\Enums\PointEvent;
use App\Enums\PointTransactionType;
use App\Models\EcoPointTransaction;
use App\Models\EnvironmentalConcern;
use App\Models\PointRule;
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
    ): ?EcoPointTransaction {
        if ($points === 0 || EcoPointTransaction::query()->where('idempotency_key', $idempotencyKey)->exists()) {
            return null;
        }

        try {
            // A savepoint keeps an outer transaction usable if a concurrent
            // request already wrote the same key.
            $transaction = DB::transaction(fn () => EcoPointTransaction::query()->create([
                'user_id' => $user->id,
                'municipality_id' => $municipalityId,
                'points' => $points,
                'type' => $type,
                'environmental_concern_id' => $concernId,
                'challenge_id' => $challengeId,
                'eco_event_id' => $ecoEventId,
                'reason' => Str::limit($reason, 250, ''),
                'idempotency_key' => $idempotencyKey,
                'created_by_id' => $createdBy?->id,
                'created_at' => $at ?? now(),
            ]));
        } catch (UniqueConstraintViolationException) {
            return null;
        }

        $this->badges->evaluate($user, at: $at);

        return $transaction;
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

    public function balance(User $user): int
    {
        return (int) EcoPointTransaction::query()->whereBelongsTo($user)->sum('points');
    }
}
