<?php

namespace App\Services\Challenges;

use App\Enums\ChallengeStatus;
use App\Models\Challenge;
use App\Models\ChallengeRevision;
use App\Models\User;
use App\Services\ActivityLogger;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Controlled challenge lifecycle:
 * Draft → Scheduled → Active ⇄ Paused → Completed → Archived.
 *
 * Every change locks the row and re-checks its status, so scheduled runs
 * and manual actions are idempotent and never issue rewards twice.
 */
class ChallengeLifecycleService
{
    /**
     * @var list<string>
     */
    public const ACTIONS = ['publish', 'unpublish', 'start', 'pause', 'resume', 'complete', 'archive'];

    public function __construct(
        private readonly ChallengeRewardService $rewards,
        private readonly ActivityLogger $activity,
    ) {}

    public function apply(Challenge $challenge, string $action, User $actor): Challenge
    {
        return DB::transaction(function () use ($challenge, $action, $actor) {
            $challenge = Challenge::query()->lockForUpdate()->findOrFail($challenge->id);
            $now = CarbonImmutable::now();
            $from = $challenge->status;

            [$to, $attributes] = match ($action) {
                'publish' => $this->publishTarget($challenge, $now),
                'unpublish' => [ChallengeStatus::Draft, ['published_at' => null]],
                'start' => [ChallengeStatus::Active, $challenge->starts_at->gt($now) ? ['starts_at' => $now] : []],
                'pause' => [ChallengeStatus::Paused, ['paused_at' => $now]],
                'resume' => $this->resumeTarget($challenge, $now),
                'complete' => [ChallengeStatus::Completed, ['completed_at' => $now]],
                'archive' => [ChallengeStatus::Archived, ['archived_at' => $now]],
                default => throw ValidationException::withMessages(['action' => 'Unknown challenge action.']),
            };

            if (! $from->canTransitionTo($to)) {
                throw ValidationException::withMessages([
                    'action' => sprintf('A %s challenge cannot be moved to %s.', strtolower($from->label()), strtolower($to->label())),
                ]);
            }

            $this->move($challenge, $to, $attributes, $actor, $action, $now);

            return $challenge;
        });
    }

    /**
     * Activate due scheduled challenges and complete ended ones. Called by
     * the scheduler and opportunistically before challenge listings.
     *
     * @return int number of challenges changed
     */
    public function syncDue(?CarbonInterface $now = null): int
    {
        $now ??= CarbonImmutable::now();
        $changed = 0;

        $due = Challenge::query()
            ->where(fn ($query) => $query
                ->where(fn ($scheduled) => $scheduled->where('status', ChallengeStatus::Scheduled)->where('starts_at', '<=', $now))
                ->orWhere(fn ($running) => $running->whereIn('status', [ChallengeStatus::Active, ChallengeStatus::Paused])->where('ends_at', '<=', $now)))
            ->pluck('id');

        foreach ($due as $id) {
            $changed += DB::transaction(function () use ($id, $now) {
                $challenge = Challenge::query()->lockForUpdate()->whereKey($id)->first();

                if ($challenge === null) {
                    return 0;
                }

                if ($challenge->status === ChallengeStatus::Scheduled && $challenge->starts_at->lte($now)) {
                    $this->move($challenge, ChallengeStatus::Active, [], null, 'auto_activate', $now);
                }

                if (in_array($challenge->status, [ChallengeStatus::Active, ChallengeStatus::Paused], true) && $challenge->ends_at->lte($now)) {
                    $this->move($challenge, ChallengeStatus::Completed, ['completed_at' => $challenge->ends_at], null, 'auto_complete', $now);
                }

                return 1;
            });
        }

        return $changed;
    }

    /**
     * @param  array<string, mixed>  $attributes
     */
    private function move(Challenge $challenge, ChallengeStatus $to, array $attributes, ?User $actor, string $action, CarbonInterface $now): void
    {
        $from = $challenge->status;
        $rulesChanged = array_key_exists('starts_at', $attributes);

        $challenge->forceFill([
            ...$attributes,
            'status' => $to,
            'updated_by_id' => $actor->id ?? $challenge->updated_by_id,
            'rules_version' => $rulesChanged ? $challenge->rules_version + 1 : $challenge->rules_version,
        ])->save();

        ChallengeRevision::query()->create([
            'challenge_id' => $challenge->id,
            'rules_version' => $challenge->rules_version,
            'change_type' => 'status_changed',
            'changed_by_id' => $actor?->id,
            'changes' => ['action' => $action, 'status' => ['from' => $from->value, 'to' => $to->value]],
            'snapshot' => $challenge->ruleSnapshot(),
        ]);

        if ($to === ChallengeStatus::Completed) {
            $this->rewards->finalize($challenge, $challenge->completed_at ?? $now, $actor?->id);
        }

        $this->activity->log('challenge.'.$action, $challenge, ['from' => $from->value, 'to' => $to->value], $actor);
    }

    /**
     * @return array{0: ChallengeStatus, 1: array<string, mixed>}
     */
    private function publishTarget(Challenge $challenge, CarbonInterface $now): array
    {
        if ($challenge->ends_at->lte($now)) {
            throw ValidationException::withMessages(['action' => 'The end date has passed. Update the schedule before publishing.']);
        }

        $to = $challenge->starts_at->gt($now) ? ChallengeStatus::Scheduled : ChallengeStatus::Active;

        return [$to, ['published_at' => $now]];
    }

    /**
     * @return array{0: ChallengeStatus, 1: array<string, mixed>}
     */
    private function resumeTarget(Challenge $challenge, CarbonInterface $now): array
    {
        if ($challenge->ends_at->lte($now)) {
            throw ValidationException::withMessages(['action' => 'This challenge has ended. Complete it instead of resuming.']);
        }

        return [ChallengeStatus::Active, ['paused_at' => null]];
    }
}
