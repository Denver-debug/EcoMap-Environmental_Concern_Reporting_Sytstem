<?php

namespace App\Models;

use App\Enums\ConcernPriority;
use App\Enums\ConcernStatus;
use App\Enums\LocationSource;
use App\Services\Jurisdiction;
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
use Illuminate\Support\Carbon;

/**
 * @property int $id
 * @property string|null $reference
 * @property int $municipality_id
 * @property int|null $barangay_id
 * @property int $reporter_id
 * @property int $concern_category_id
 * @property string $description
 * @property string|null $location_description
 * @property string $latitude
 * @property string $longitude
 * @property LocationSource $location_source
 * @property ConcernStatus $status
 * @property ConcernPriority $priority
 * @property int|null $assigned_to_id
 * @property int|null $duplicate_of_id
 * @property Carbon $submitted_at
 * @property Carbon|null $verified_at
 * @property Carbon|null $resolved_at
 * @property bool $is_demo
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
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
 */
#[Fillable([
    'municipality_id', 'barangay_id', 'reporter_id', 'concern_category_id', 'description',
    'location_description', 'latitude', 'longitude', 'location_source', 'submitted_at',
])]
class EnvironmentalConcern extends Model
{
    /** @use HasFactory<EnvironmentalConcernFactory> */
    use HasFactory;

    /**
     * @var array<string, mixed>
     */
    protected $attributes = [
        'status' => 'submitted',
        'priority' => 'normal',
        'location_source' => 'manual',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'latitude' => 'decimal:7',
            'longitude' => 'decimal:7',
            'location_source' => LocationSource::class,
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
