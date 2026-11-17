<?php

namespace App\Models;

use App\Enums\ConcernPriority;
use App\Enums\ConcernStatus;
use App\Enums\LocationSource;
use App\Models\Concerns\Filterable;
use App\Services\Jurisdiction;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;
use Database\Factories\EnvironmentalConcernFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Scope;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use LogicException;

/**
 * @property int $id
 * @property string|null $reference
 * @property int $municipality_id
 * @property int|null $barangay_id
 * @property int $reporter_id
 * @property int $concern_category_id
 * @property string $description
 * @property string|null $location_description
 * @property string|null $location_address
 * @property string $latitude
 * @property string $longitude
 * @property LocationSource $location_source
 * @property int|null $location_accuracy_m
 * @property ConcernStatus $status
 * @property ConcernPriority $priority
 * @property int|null $assigned_to_id
 * @property int|null $duplicate_of_id
 * @property CarbonImmutable $submitted_at
 * @property CarbonImmutable|null $verified_at
 * @property CarbonImmutable|null $resolved_at
 * @property bool $is_demo
 * @property CarbonImmutable|null $created_at
 * @property CarbonImmutable|null $updated_at
 * @property-read Municipality $municipality
 * @property-read Barangay|null $barangay
 * @property-read User $reporter
 * @property-read ConcernCategory $category
 * @property-read User|null $assignee
 * @property-read EnvironmentalConcern|null $duplicateOf
 * @property-read ConcernAssignment|null $currentAssignment
 * @property-read Resolution|null $activeResolution
 * @property-read Collection<int, ConcernEvidence> $evidence
 * @property-read Collection<int, ConcernStatusHistory> $statusHistories
 * @property-read Collection<int, ConcernAssignment> $assignments
 * @property-read Collection<int, ConcernResponse> $responses
 * @property-read Collection<int, Resolution> $resolutions
 * @property-read Collection<int, ConcernFollowUp> $followUps
 * @property-read ConcernFollowUp|null $openFollowUp
 */
#[Fillable([
    'municipality_id', 'barangay_id', 'reporter_id', 'concern_category_id', 'description',
    'location_description', 'location_address', 'latitude', 'longitude', 'location_source',
    'location_accuracy_m', 'submitted_at',
])]
class EnvironmentalConcern extends Model
{
    /** @use HasFactory<EnvironmentalConcernFactory> */
    use Filterable, HasFactory;

    /**
     * @var array<string, mixed>
     */
    protected $attributes = [
        'status' => 'submitted',
        'priority' => 'normal',
        'location_source' => 'manual',
    ];

    /**
     * The submitted location is evidence: once saved, nobody (including MENRO
     * personnel) can move it. A wrong pin is handled by rejecting the report.
     */
    protected static function booted(): void
    {
        static::updating(function (self $concern) {
            if ($concern->isDirty(self::LOCKED_LOCATION_ATTRIBUTES)) {
                throw new LogicException('A submitted report location cannot be changed.');
            }
        });
    }

    /**
     * @var list<string>
     */
    public const LOCKED_LOCATION_ATTRIBUTES = ['latitude', 'longitude', 'location_source', 'location_accuracy_m'];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'latitude' => 'decimal:7',
            'longitude' => 'decimal:7',
            'location_source' => LocationSource::class,
            'location_accuracy_m' => 'integer',
            'status' => ConcernStatus::class,
            'priority' => ConcernPriority::class,
            'submitted_at' => 'datetime',
            'verified_at' => 'datetime',
            'resolved_at' => 'datetime',
            'is_demo' => 'boolean',
        ];
    }

    /**
     * Restrict the query to the reports the user may open.
     *
     * @param  Builder<self>  $query
     */
    #[Scope]
    protected function visibleTo(Builder $query, User $user): void
    {
        app(Jurisdiction::class)->scopeConcerns($query, $user);
    }

    /**
     * Reports that need MENRO attention, using the documented criteria in
     * config/ecomap.php (attention.*).
     *
     * @param  Builder<self>  $query
     */
    #[Scope]
    protected function needsAttention(Builder $query): void
    {
        $verificationCutoff = now()->subHours((int) config('ecomap.attention.verification_hours', 48));
        $responseCutoff = now()->subHours((int) config('ecomap.attention.response_hours', 72));
        $working = [ConcernStatus::Assigned->value, ConcernStatus::InProgress->value];

        $query->where(function (Builder $attention) use ($verificationCutoff, $responseCutoff, $working) {
            $attention
                ->where(fn (Builder $overdue) => $overdue
                    ->whereIn('status', array_map(fn (ConcernStatus $status) => $status->value, ConcernStatus::pendingVerification()))
                    ->where('submitted_at', '<', $verificationCutoff))
                ->orWhere(fn (Builder $pastTarget) => $pastTarget
                    ->whereIn('status', $working)
                    ->whereHas('currentAssignment', fn (Builder $assignment) => $assignment->whereDate('target_date', '<', now()->toDateString())))
                ->orWhere(fn (Builder $silent) => $silent
                    ->whereIn('status', $working)
                    ->whereHas('currentAssignment', fn (Builder $assignment) => $assignment->where('assigned_at', '<', $responseCutoff))
                    ->whereDoesntHave('responses', fn (Builder $response) => $response->where('responded_at', '>=', $responseCutoff)))
                ->orWhere(fn (Builder $priority) => $priority
                    ->where('priority', ConcernPriority::High->value)
                    ->whereNotIn('status', [ConcernStatus::Resolved->value, ConcernStatus::Rejected->value, ConcernStatus::Duplicate->value]))
                ->orWhere(fn (Builder $persists) => $persists
                    ->where('status', ConcernStatus::Resolved->value)
                    ->whereHas('openFollowUp'));
        });
    }

    /**
     * Human-readable reasons this report needs attention. Expects
     * currentAssignment, responses, and openFollowUp to be loaded.
     *
     * @return list<string>
     */
    public function attentionReasons(): array
    {
        $reasons = [];
        $now = now();

        if (in_array($this->status, ConcernStatus::pendingVerification(), true)
            && $this->submitted_at->lt($now->subHours((int) config('ecomap.attention.verification_hours', 48)))) {
            $reasons[] = 'Verification overdue';
        }

        if (in_array($this->status, [ConcernStatus::Assigned, ConcernStatus::InProgress], true) && $this->currentAssignment !== null) {
            if ($this->currentAssignment->target_date !== null && $this->currentAssignment->target_date->lt($now->startOfDay())) {
                $reasons[] = 'Past target date';
            }

            $responseCutoff = $now->subHours((int) config('ecomap.attention.response_hours', 72));
            $recentResponse = $this->responses->contains(fn (ConcernResponse $response) => $response->responded_at->gte($responseCutoff));

            if ($this->currentAssignment->assigned_at->lt($responseCutoff) && ! $recentResponse) {
                $reasons[] = 'No recent response';
            }
        }

        if ($this->priority === ConcernPriority::High
            && ! in_array($this->status, [ConcernStatus::Resolved, ConcernStatus::Rejected, ConcernStatus::Duplicate], true)) {
            $reasons[] = 'High priority';
        }

        if ($this->status === ConcernStatus::Resolved && $this->openFollowUp !== null) {
            $reasons[] = 'Reporter says it persists';
        }

        return $reasons;
    }

    /**
     * @return BelongsTo<Municipality, $this>
     */
    public function municipality(): BelongsTo
    {
        return $this->belongsTo(Municipality::class);
    }

    /**
     * @return BelongsTo<Barangay, $this>
     */
    public function barangay(): BelongsTo
    {
        return $this->belongsTo(Barangay::class);
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function reporter(): BelongsTo
    {
        return $this->belongsTo(User::class, 'reporter_id');
    }

    /**
     * @return BelongsTo<ConcernCategory, $this>
     */
    public function category(): BelongsTo
    {
        return $this->belongsTo(ConcernCategory::class, 'concern_category_id');
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function assignee(): BelongsTo
    {
        return $this->belongsTo(User::class, 'assigned_to_id');
    }

    /**
     * @return BelongsTo<EnvironmentalConcern, $this>
     */
    public function duplicateOf(): BelongsTo
    {
        return $this->belongsTo(EnvironmentalConcern::class, 'duplicate_of_id');
    }

    /**
     * @return HasMany<ConcernEvidence, $this>
     */
    public function evidence(): HasMany
    {
        return $this->hasMany(ConcernEvidence::class);
    }

    /**
     * @return HasMany<ConcernStatusHistory, $this>
     */
    public function statusHistories(): HasMany
    {
        return $this->hasMany(ConcernStatusHistory::class)->orderBy('created_at')->orderBy('id');
    }

    /**
     * @return HasMany<ConcernAssignment, $this>
     */
    public function assignments(): HasMany
    {
        return $this->hasMany(ConcernAssignment::class)->orderBy('assigned_at');
    }

    /**
     * @return HasOne<ConcernAssignment, $this>
     */
    public function currentAssignment(): HasOne
    {
        return $this->hasOne(ConcernAssignment::class)->whereNull('ended_at');
    }

    /**
     * @return HasMany<ConcernResponse, $this>
     */
    public function responses(): HasMany
    {
        return $this->hasMany(ConcernResponse::class)->orderBy('responded_at')->orderBy('id');
    }

    /**
     * @return HasMany<Resolution, $this>
     */
    public function resolutions(): HasMany
    {
        return $this->hasMany(Resolution::class)->orderBy('resolved_at');
    }

    /**
     * @return HasOne<Resolution, $this>
     */
    public function activeResolution(): HasOne
    {
        return $this->hasOne(Resolution::class)->whereNull('superseded_at');
    }

    /**
     * @return HasMany<ConcernFollowUp, $this>
     */
    public function followUps(): HasMany
    {
        return $this->hasMany(ConcernFollowUp::class)->orderBy('created_at')->orderBy('id');
    }

    /**
     * A follow-up MENRO has not answered yet.
     *
     * @return HasOne<ConcernFollowUp, $this>
     */
    public function openFollowUp(): HasOne
    {
        return $this->hasOne(ConcernFollowUp::class)->whereNull('closed_at');
    }

    /**
     * @return HasMany<EcoPointTransaction, $this>
     */
    public function pointTransactions(): HasMany
    {
        return $this->hasMany(EcoPointTransaction::class);
    }

    public static function referenceFor(int $id, CarbonInterface $submittedAt): string
    {
        return sprintf('ECO-%s-%06d', $submittedAt->format('Y'), $id);
    }
}
