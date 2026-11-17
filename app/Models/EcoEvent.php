<?php

namespace App\Models;

use App\Enums\EcoEventStatus;
use App\Enums\EcoEventType;
use App\Models\Concerns\Filterable;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;
use Database\Factories\EcoEventFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * A clean-up, tree planting, or other activity MENRO organizes. Residents
 * register for a ticket; attendance is recorded only when MENRO staff
 * check the ticket in at the event.
 *
 * @property int $id
 * @property int $municipality_id
 * @property int|null $barangay_id
 * @property string $title
 * @property string $description
 * @property EcoEventType $type
 * @property EcoEventStatus $status
 * @property string $location_name
 * @property string|null $latitude
 * @property string|null $longitude
 * @property CarbonImmutable $starts_at
 * @property CarbonImmutable $ends_at
 * @property int|null $capacity
 * @property int $points
 * @property string|null $what_to_bring
 * @property string|null $cancellation_reason
 * @property bool $is_demo
 * @property int|null $created_by_id
 * @property int|null $updated_by_id
 * @property CarbonImmutable|null $published_at
 * @property CarbonImmutable|null $cancelled_at
 * @property CarbonImmutable|null $reminded_at
 * @property CarbonImmutable|null $created_at
 * @property CarbonImmutable|null $updated_at
 * @property-read Municipality $municipality
 * @property-read Barangay|null $barangay
 * @property-read User|null $createdBy
 * @property-read User|null $updatedBy
 * @property-read Collection<int, EcoEventRegistration> $registrations
 */
#[Fillable([
    'municipality_id', 'barangay_id', 'title', 'description', 'type', 'location_name', 'latitude', 'longitude',
    'starts_at', 'ends_at', 'capacity', 'points', 'what_to_bring',
])]
class EcoEvent extends Model
{
    /** @use HasFactory<EcoEventFactory> */
    use Filterable, HasFactory;

    /**
     * @var array<string, mixed>
     */
    protected $attributes = [
        'status' => 'draft',
        'points' => 0,
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'type' => EcoEventType::class,
            'status' => EcoEventStatus::class,
            'latitude' => 'decimal:7',
            'longitude' => 'decimal:7',
            'starts_at' => 'datetime',
            'ends_at' => 'datetime',
            'capacity' => 'integer',
            'points' => 'integer',
            'is_demo' => 'boolean',
            'published_at' => 'datetime',
            'cancelled_at' => 'datetime',
            'reminded_at' => 'datetime',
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
     * @return BelongsTo<Barangay, $this>
     */
    public function barangay(): BelongsTo
    {
        return $this->belongsTo(Barangay::class);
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
     * @return HasMany<EcoEventRegistration, $this>
     */
    public function registrations(): HasMany
    {
        return $this->hasMany(EcoEventRegistration::class);
    }

    /**
     * upcoming, ongoing, or ended, from the schedule alone.
     */
    public function phase(?CarbonInterface $now = null): string
    {
        $now ??= CarbonImmutable::now();

        return match (true) {
            $now->lt($this->starts_at) => 'upcoming',
            $now->lt($this->ends_at) => 'ongoing',
            default => 'ended',
        };
    }

    public function hasEnded(?CarbonInterface $now = null): bool
    {
        return $this->phase($now) === 'ended';
    }

    /**
     * Residents can register for published events until they end, so
     * walk-ins can sign up on the spot.
     */
    public function acceptsRegistrations(?CarbonInterface $now = null): bool
    {
        return $this->status === EcoEventStatus::Published && ! $this->hasEnded($now);
    }

    public function checkInOpensAt(): CarbonImmutable
    {
        return $this->starts_at->subMinutes((int) config('ecomap.events.check_in_opens_minutes', 60));
    }

    public function checkInClosesAt(): CarbonImmutable
    {
        return $this->ends_at->addMinutes((int) config('ecomap.events.check_in_closes_minutes', 120));
    }

    public function checkInOpen(?CarbonInterface $now = null): bool
    {
        $now ??= CarbonImmutable::now();

        return $this->status === EcoEventStatus::Published
            && $now->gte($this->checkInOpensAt())
            && $now->lte($this->checkInClosesAt());
    }

    /**
     * @return array{lat: float, lng: float}|null
     */
    public function location(): ?array
    {
        if ($this->latitude === null || $this->longitude === null) {
            return null;
        }

        return ['lat' => (float) $this->latitude, 'lng' => (float) $this->longitude];
    }
}
