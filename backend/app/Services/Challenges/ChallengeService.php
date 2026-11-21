<?php

namespace App\Services\Challenges;

use App\Enums\ChallengeEntrant;
use App\Enums\ChallengeScope;
use App\Enums\ChallengeStatus;
use App\Enums\ChallengeType;
use App\Models\Challenge;
use App\Models\ChallengeRevision;
use App\Models\User;
use App\Services\ActivityLogger;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Creates, edits, and duplicates challenges while protecting fairness:
 * rule and reward fields lock once a challenge is live, and every change is
 * recorded as an immutable revision.
 */
class ChallengeService
{
    /**
     * Fields that may still change while a challenge is live.
     *
     * @var list<string>
     */
    private const LIVE_EDITABLE = ['title', 'description', 'instructions', 'ends_at'];

    public function __construct(private readonly ActivityLogger $activity) {}

    /**
     * @param  array<string, mixed>  $attributes
     * @param  list<int>  $barangayIds
     * @param  list<int>  $categoryIds
     */
    public function create(array $attributes, array $barangayIds, array $categoryIds, User $actor, bool $isDemo = false): Challenge
    {
        return DB::transaction(function () use ($attributes, $barangayIds, $categoryIds, $actor, $isDemo) {
            $challenge = new Challenge($this->normalize($attributes));
            $challenge->forceFill([
                'status' => ChallengeStatus::Draft,
                'created_by_id' => $actor->id,
                'updated_by_id' => $actor->id,
                'is_demo' => $isDemo,
            ])->save();

            $this->syncFilters($challenge, $barangayIds, $categoryIds);
            $this->revision($challenge, 'created', $actor, null);
            $this->activity->log('challenge.created', $challenge, ['title' => $challenge->title], $actor);

            return $challenge;
        });
    }

    /**
     * @param  array<string, mixed>  $attributes
     * @param  list<int>|null  $barangayIds  null leaves barangays unchanged
     * @param  list<int>|null  $categoryIds  null leaves categories unchanged
     */
    public function update(Challenge $challenge, array $attributes, ?array $barangayIds, ?array $categoryIds, User $actor): Challenge
    {
        return DB::transaction(function () use ($challenge, $attributes, $barangayIds, $categoryIds, $actor) {
            $challenge = Challenge::query()->lockForUpdate()->with(['barangays:id', 'categories:id'])->findOrFail($challenge->id);
            $status = $challenge->status;

            if (in_array($status, [ChallengeStatus::Completed, ChallengeStatus::Archived], true)) {
                throw ValidationException::withMessages(['status' => 'Completed and archived challenges are read-only so results stay explainable.']);
            }

            $before = $challenge->ruleSnapshot();
            $challenge->fill($this->normalize($attributes));

            $barangaysChanged = $barangayIds !== null && $this->idsDiffer($challenge->barangays->modelKeys(), $barangayIds);
            $categoriesChanged = $categoryIds !== null && $this->idsDiffer($challenge->categories->modelKeys(), $categoryIds);
            $dirty = array_keys($challenge->getDirty());
            $ruleFieldsChanged = array_values(array_intersect($dirty, Challenge::RULE_FIELDS));

            if (! $status->rulesEditable()) {
                $locked = array_values(array_diff($dirty, self::LIVE_EDITABLE));

                if ($locked !== [] || $barangaysChanged || $categoriesChanged) {
                    throw ValidationException::withMessages([
                        'status' => 'Rules, scope, schedule start, and rewards are locked while a challenge is live. Duplicate it to run a changed version.',
                    ]);
                }

                if ($challenge->isDirty('ends_at') && $challenge->ends_at->lt(CarbonImmutable::parse((string) $challenge->getOriginal('ends_at')))) {
                    throw ValidationException::withMessages(['ends_at' => 'A live challenge can be extended but not shortened. Complete it to end early.']);
                }
            }

            if ($dirty === [] && ! $barangaysChanged && ! $categoriesChanged) {
                return $challenge;
            }

            $rulesChanged = $ruleFieldsChanged !== [] || $barangaysChanged || $categoriesChanged;

            $challenge->forceFill([
                'updated_by_id' => $actor->id,
                // Draft edits are not versioned; published rule changes are.
                'rules_version' => $rulesChanged && $status !== ChallengeStatus::Draft ? $challenge->rules_version + 1 : $challenge->rules_version,
            ])->save();

            $this->syncFilters($challenge, $barangaysChanged ? $barangayIds : null, $categoriesChanged ? $categoryIds : null);

            $after = $challenge->refresh()->ruleSnapshot();
            $changes = [];

            foreach ($after as $key => $value) {
                if (($before[$key] ?? null) !== $value && $key !== 'rules_version') {
                    $changes[$key] = ['from' => $before[$key] ?? null, 'to' => $value];
                }
            }

            foreach (array_intersect($dirty, ['description', 'instructions']) as $field) {
                $changes[$field] = ['changed' => true];
            }

            $this->revision($challenge, 'updated', $actor, $changes);
            $this->activity->log('challenge.updated', $challenge, ['fields' => array_keys($changes)], $actor);

            return $challenge;
        });
    }

    /**
     * Copy a challenge's configuration into a new draft.
     */
    public function duplicate(Challenge $challenge, User $actor): Challenge
    {
        $challenge->loadMissing(['barangays:id', 'categories:id']);

        $attributes = $challenge->only([
            'description', 'instructions', 'type', 'scope', 'municipality_id', 'starts_at', 'ends_at',
            'requires_enrollment', 'metric', 'target_value', 'scoring_method', 'reward_points', 'reward_badge_id',
            'max_rewarded_participants', 'per_user_daily_cap', 'entrant_type', 'entry_limit',
        ]);
        $attributes['title'] = mb_substr('Copy of '.$challenge->title, 0, 160);

        return $this->create(
            $attributes,
            array_values(array_map('intval', $challenge->barangays->modelKeys())),
            array_values(array_map('intval', $challenge->categories->modelKeys())),
            $actor,
        );
    }

    /**
     * @param  array<string, mixed>  $attributes
     * @return array<string, mixed>
     */
    private function normalize(array $attributes): array
    {
        if (($attributes['scope'] ?? null) === ChallengeScope::Platform->value || ($attributes['scope'] ?? null) === ChallengeScope::Platform) {
            $attributes['municipality_id'] = null;
        }

        // Who enters and how often applies to photo contests only.
        if (array_key_exists('type', $attributes)) {
            $type = $attributes['type'] instanceof ChallengeType ? $attributes['type'] : ChallengeType::tryFrom((string) $attributes['type']);

            if ($type !== ChallengeType::PhotoContest) {
                $attributes['entrant_type'] = ChallengeEntrant::Individual->value;
                $attributes['entry_limit'] = null;
            }
        }

        return $attributes;
    }

    /**
     * @param  list<int>|null  $barangayIds
     * @param  list<int>|null  $categoryIds
     */
    private function syncFilters(Challenge $challenge, ?array $barangayIds, ?array $categoryIds): void
    {
        if ($barangayIds !== null) {
            $challenge->barangays()->sync($challenge->scope === ChallengeScope::Barangay ? $barangayIds : []);
        }

        if ($categoryIds !== null) {
            $challenge->categories()->sync($categoryIds);
        }

        $challenge->unsetRelation('barangays')->unsetRelation('categories');
    }

    /**
     * @param  array<int|string>  $current
     * @param  list<int>  $next
     */
    private function idsDiffer(array $current, array $next): bool
    {
        $current = array_map('intval', $current);
        sort($current);
        sort($next);

        return $current !== $next;
    }

    /**
     * @param  array<string, mixed>|null  $changes
     */
    private function revision(Challenge $challenge, string $type, User $actor, ?array $changes): void
    {
        ChallengeRevision::query()->create([
            'challenge_id' => $challenge->id,
            'rules_version' => $challenge->rules_version,
            'change_type' => $type,
            'changed_by_id' => $actor->id,
            'changes' => $changes,
            'snapshot' => $challenge->ruleSnapshot(),
        ]);
    }
}
