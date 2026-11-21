<?php

namespace App\Models;

use App\Enums\ChallengeEntrant;
use App\Enums\ChallengeMetric;
use App\Enums\ChallengeScope;
use App\Enums\ChallengeStatus;
use App\Enums\ChallengeType;
use App\Enums\ScoringMethod;
use App\Models\Concerns\Filterable;
use Carbon\CarbonImmutable;
use Database\Factories\ChallengeFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * @property int $id
 * @property string $title
 * @property string $description
 * @property string|null $instructions
 * @property ChallengeType $type
 * @property ChallengeScope $scope
 * @property ChallengeEntrant $entrant_type
 * @property int|null $municipality_id
 * @property ChallengeStatus $status
 * @property CarbonImmutable $starts_at
 * @property CarbonImmutable $ends_at
 * @property bool $requires_enrollment
 * @property ChallengeMetric $metric
 * @property int $target_value
 * @property ScoringMethod $scoring_method
 * @property int $reward_points
 * @property int|null $reward_badge_id
 * @property int|null $max_rewarded_participants
 * @property int|null $per_user_daily_cap
 * @property int|null $entry_limit
 * @property int $rules_version
 * @property bool $is_demo
 * @property int|null $created_by_id
 * @property int|null $updated_by_id
 * @property CarbonImmutable|null $published_at
 * @property CarbonImmutable|null $paused_at
 * @property CarbonImmutable|null $completed_at
 * @property CarbonImmutable|null $archived_at
 * @property CarbonImmutable|null $created_at
 * @property CarbonImmutable|null $updated_at
 * @property-read Municipality|null $municipality
 * @property-read Badge|null $rewardBadge
 * @property-read User|null $createdBy
 * @property-read User|null $updatedBy
 * @property-read Collection<int, Barangay> $barangays
 * @property-read Collection<int, ConcernCategory> $categories
 * @property-read Collection<int, ChallengeParticipation> $participations
 * @property-read Collection<int, ChallengeWinner> $winners
 */
#[Fillable([
    'title', 'description', 'instructions', 'type', 'scope', 'municipality_id', 'starts_at', 'ends_at',
    'requires_enrollment', 'metric', 'target_value', 'scoring_method', 'reward_points', 'reward_badge_id',
    'max_rewarded_participants', 'per_user_daily_cap', 'entrant_type', 'entry_limit',
])]
class Challenge extends Model
{
    /** @use HasFactory<ChallengeFactory> */
    use Filterable, HasFactory;

    /**
     * Fields that define how progress and rewards are calculated. They are
     * locked once a challenge goes live.
     *
     * @var list<string>
     */
    public const RULE_FIELDS = [
        'type', 'scope', 'municipality_id', 'starts_at', 'requires_enrollment', 'metric', 'target_value',
        'scoring_method', 'reward_points', 'reward_badge_id', 'max_rewarded_participants', 'per_user_daily_cap',
        'entrant_type', 'entry_limit',
    ];

    /**
     * @var array<string, mixed>
     */
    protected $attributes = [
        'status' => 'draft',
        'entrant_type' => 'individual',
        'rules_version' => 1,
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'type' => ChallengeType::class,
            'scope' => ChallengeScope::class,
            'entrant_type' => ChallengeEntrant::class,
            'status' => ChallengeStatus::class,
            'metric' => ChallengeMetric::class,
            'scoring_method' => ScoringMethod::class,
            'starts_at' => 'datetime',
            'ends_at' => 'datetime',
            'requires_enrollment' => 'boolean',
            'target_value' => 'integer',
            'reward_points' => 'integer',
            'max_rewarded_participants' => 'integer',
            'per_user_daily_cap' => 'integer',
            'entry_limit' => 'integer',
            'rules_version' => 'integer',
            'is_demo' => 'boolean',
            'published_at' => 'datetime',
            'paused_at' => 'datetime',
            'completed_at' => 'datetime',
            'archived_at' => 'datetime',
        ];
    }

    /**
     * @return BelongsTo<Municipality, $this>
     */
    public function municipality(): BelongsTo
    {
        return $this->belongsTo(Municipality::class);
    }

    /**
     * @return BelongsTo<Badge, $this>
     */
    public function rewardBadge(): BelongsTo
    {
        return $this->belongsTo(Badge::class, 'reward_badge_id');
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function createdBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by_id');
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function updatedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'updated_by_id');
    }

    /**
     * @return BelongsToMany<Barangay, $this>
     */
    public function barangays(): BelongsToMany
    {
        return $this->belongsToMany(Barangay::class, 'challenge_barangays');
    }

    /**
     * @return BelongsToMany<ConcernCategory, $this>
     */
    public function categories(): BelongsToMany
    {
        return $this->belongsToMany(ConcernCategory::class, 'challenge_categories');
    }

    /**
     * @return HasMany<ChallengeParticipation, $this>
     */
    public function participations(): HasMany
    {
        return $this->hasMany(ChallengeParticipation::class);
    }

    /**
     * @return HasMany<ChallengeProgressEvent, $this>
     */
    public function progressEvents(): HasMany
    {
        return $this->hasMany(ChallengeProgressEvent::class);
    }

    /**
     * @return HasMany<ChallengeRevision, $this>
     */
    public function revisions(): HasMany
    {
        return $this->hasMany(ChallengeRevision::class)->orderByDesc('created_at')->orderByDesc('id');
    }

    /**
     * @return HasMany<EcoPointTransaction, $this>
     */
    public function rewardTransactions(): HasMany
    {
        return $this->hasMany(EcoPointTransaction::class);
    }

    /**
     * Podium places: winning contest entries or leading barangays.
     *
     * @return HasMany<ChallengeWinner, $this>
     */
    public function winners(): HasMany
    {
        return $this->hasMany(ChallengeWinner::class)->orderBy('rank')->orderBy('id');
    }

    /**
     * @return HasMany<GalleryPost, $this>
     */
    public function entries(): HasMany
    {
        return $this->hasMany(GalleryPost::class);
    }

    public function isMission(): bool
    {
        return $this->type === ChallengeType::TimeBoundMission;
    }

    public function isContest(): bool
    {
        return $this->type === ChallengeType::PhotoContest;
    }

    public function isBarangayContest(): bool
    {
        return $this->isContest() && $this->entrant_type === ChallengeEntrant::Barangay;
    }

    /**
     * Entries each resident (or barangay) may submit to a photo contest.
     */
    public function entryLimit(): int
    {
        return max(1, $this->entry_limit ?? 1);
    }

    /**
     * Rule configuration captured in revisions and completion snapshots.
     *
     * @return array<string, mixed>
     */
    public function ruleSnapshot(): array
    {
        $this->loadMissing(['barangays:id,name', 'categories:id,name', 'rewardBadge:id,name']);

        return [
            'title' => $this->title,
            'type' => $this->type->value,
            'scope' => $this->scope->value,
            'entrant_type' => $this->entrant_type->value,
            'municipality_id' => $this->municipality_id,
            'barangays' => $this->barangays->map(fn (Barangay $barangay) => ['id' => $barangay->id, 'name' => $barangay->name])->values()->all(),
            'categories' => $this->categories->map(fn (ConcernCategory $category) => ['id' => $category->id, 'name' => $category->name])->values()->all(),
            'starts_at' => $this->starts_at->toIso8601String(),
            'ends_at' => $this->ends_at->toIso8601String(),
            'requires_enrollment' => $this->requires_enrollment,
            'metric' => $this->metric->value,
            'target_value' => $this->target_value,
            'scoring_method' => $this->scoring_method->value,
            'reward_points' => $this->reward_points,
            'reward_badge' => $this->rewardBadge?->name,
            'max_rewarded_participants' => $this->max_rewarded_participants,
            'per_user_daily_cap' => $this->per_user_daily_cap,
            'entry_limit' => $this->entry_limit,
            'rules_version' => $this->rules_version,
        ];
    }
}
