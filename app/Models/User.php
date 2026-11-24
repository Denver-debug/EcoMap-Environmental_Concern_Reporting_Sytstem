<?php

namespace App\Models;

use App\Enums\Appearance;
use App\Enums\RoleSlug;
use App\Enums\UserStatus;
use App\Models\Concerns\Filterable;
use Carbon\CarbonImmutable;
use Database\Factories\UserFactory;
use Illuminate\Contracts\Auth\MustVerifyEmail;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Illuminate\Support\Str;

/**
 * @property int $id
 * @property string $name
 * @property string $email
 * @property string|null $pending_email a new address waiting for its owner to confirm it
 * @property string|null $phone
 * @property int|null $municipality_id
 * @property int|null $barangay_id
 * @property CarbonImmutable|null $email_verified_at
 * @property string|null $password null for accounts that only sign in with Google
 * @property string|null $google_id
 * @property string|null $avatar_url
 * @property UserStatus $status
 * @property Appearance|null $appearance
 * @property list<string>|null $completed_tours areas whose walkthrough was finished or skipped
 * @property bool $is_demo
 * @property CarbonImmutable|null $last_login_at
 * @property string|null $remember_token
 * @property string|null $two_factor_secret authenticator app secret (encrypted)
 * @property list<string>|null $two_factor_recovery_codes keyed hashes of unused recovery codes (encrypted)
 * @property CarbonImmutable|null $two_factor_confirmed_at
 * @property int|null $two_factor_last_step
 * @property CarbonImmutable|null $created_at
 * @property CarbonImmutable|null $updated_at
 * @property-read Municipality|null $municipality
 * @property-read Barangay|null $barangay
 * @property-read Collection<int, RoleAssignment> $roleAssignments
 * @property-read Collection<int, PushSubscription> $pushSubscriptions
 * @property-read Pet|null $pet
 */
#[Fillable(['name', 'email', 'phone', 'password', 'municipality_id', 'barangay_id', 'appearance'])]
#[Hidden(['password', 'remember_token', 'google_id', 'two_factor_secret', 'two_factor_recovery_codes', 'two_factor_last_step'])]
class User extends Authenticatable implements MustVerifyEmail
{
    /** @use HasFactory<UserFactory> */
    use Filterable, HasFactory, Notifiable;

    /**
     * @var array<string, mixed>
     */
    protected $attributes = [
        'status' => 'active',
        'is_demo' => false,
    ];

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'password' => 'hashed',
            'status' => UserStatus::class,
            'appearance' => Appearance::class,
            'completed_tours' => 'array',
            'is_demo' => 'boolean',
            'last_login_at' => 'datetime',
            'two_factor_secret' => 'encrypted',
            'two_factor_recovery_codes' => 'encrypted:array',
            'two_factor_confirmed_at' => 'datetime',
            'two_factor_last_step' => 'integer',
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
     * @return HasMany<RoleAssignment, $this>
     */
    public function roleAssignments(): HasMany
    {
        return $this->hasMany(RoleAssignment::class);
    }

    /**
     * @return HasMany<EnvironmentalConcern, $this>
     */
    public function reportedConcerns(): HasMany
    {
        return $this->hasMany(EnvironmentalConcern::class, 'reporter_id');
    }

    /**
     * @return HasMany<EnvironmentalConcern, $this>
     */
    public function assignedConcerns(): HasMany
    {
        return $this->hasMany(EnvironmentalConcern::class, 'assigned_to_id');
    }

    /**
     * @return HasMany<EcoPointTransaction, $this>
     */
    public function pointTransactions(): HasMany
    {
        return $this->hasMany(EcoPointTransaction::class);
    }

    /**
     * @return HasMany<RewardRedemption, $this>
     */
    public function rewardRedemptions(): HasMany
    {
        return $this->hasMany(RewardRedemption::class);
    }

    /**
     * Browsers and installed apps that receive push notifications.
     *
     * @return HasMany<PushSubscription, $this>
     */
    public function pushSubscriptions(): HasMany
    {
        return $this->hasMany(PushSubscription::class);
    }

    /**
     * @return BelongsToMany<Badge, $this>
     */
    public function badges(): BelongsToMany
    {
        return $this->belongsToMany(Badge::class, 'user_badges')
            ->withPivot(['earned_at', 'challenge_id']);
    }

    /**
     * @return HasMany<ChallengeParticipation, $this>
     */
    public function challengeParticipations(): HasMany
    {
        return $this->hasMany(ChallengeParticipation::class);
    }

    /**
     * @return HasMany<EcoEventRegistration, $this>
     */
    public function eventRegistrations(): HasMany
    {
        return $this->hasMany(EcoEventRegistration::class);
    }

    /**
     * @return HasMany<GalleryPost, $this>
     */
    public function galleryPosts(): HasMany
    {
        return $this->hasMany(GalleryPost::class);
    }

    /**
     * The resident's eco pet, once adopted.
     *
     * @return HasOne<Pet, $this>
     */
    public function pet(): HasOne
    {
        return $this->hasOne(Pet::class);
    }

    public function isActive(): bool
    {
        return $this->status === UserStatus::Active;
    }

    public function hasPassword(): bool
    {
        return $this->password !== null;
    }

    /**
     * Signing in also needs a code from an authenticator app.
     */
    public function hasTwoFactorEnabled(): bool
    {
        return $this->two_factor_confirmed_at !== null && $this->two_factor_secret !== null;
    }

    /**
     * Community members choose their municipality when they register; an
     * account created through Google sign-in has to finish this step first.
     */
    public function hasCompleteProfile(): bool
    {
        return $this->municipality_id !== null || $this->isStaffMember();
    }

    /**
     * Role assignments with their role, loaded once per request.
     *
     * @return Collection<int, RoleAssignment>
     */
    public function assignments(): Collection
    {
        $this->loadMissing(['roleAssignments.role', 'roleAssignments.office']);

        // Barangay officials only, and never the boundary geometry.
        $unloaded = $this->roleAssignments->filter(fn (RoleAssignment $assignment) => $assignment->barangay_id !== null && ! $assignment->relationLoaded('barangay'));

        if ($unloaded->isNotEmpty()) {
            $unloaded->load('barangay:id,name,municipality_id');
        }

        return $this->roleAssignments;
    }

    public function hasRole(RoleSlug ...$roles): bool
    {
        return $this->assignments()->contains(
            fn (RoleAssignment $assignment) => in_array($assignment->role->slug, $roles, true),
        );
    }

    public function isSystemAdmin(): bool
    {
        return $this->hasRole(RoleSlug::SystemAdmin);
    }

    public function isStaffMember(): bool
    {
        return $this->hasRole(RoleSlug::SystemAdmin, RoleSlug::DistrictAdmin, RoleSlug::MenroAdmin, RoleSlug::MenroStaff);
    }

    /**
     * @return list<RoleSlug>
     */
    public function roleSlugs(): array
    {
        return array_values($this->assignments()
            ->map(fn (RoleAssignment $assignment) => $assignment->role->slug)
            ->unique()
            ->all());
    }

    /**
     * IDs of the MENRO offices where the user holds one of the given roles.
     *
     * @return list<int>
     */
    public function officeIdsFor(RoleSlug ...$roles): array
    {
        return array_values($this->assignments()
            ->filter(fn (RoleAssignment $assignment) => $assignment->menro_office_id !== null
                && in_array($assignment->role->slug, $roles, true))
            ->map(fn (RoleAssignment $assignment) => (int) $assignment->menro_office_id)
            ->unique()
            ->all());
    }

    /**
     * IDs of the municipalities whose office the user serves in one of the given roles.
     *
     * @return list<int>
     */
    public function officeMunicipalityIdsFor(RoleSlug ...$roles): array
    {
        return array_values($this->assignments()
            ->filter(fn (RoleAssignment $assignment) => $assignment->office !== null
                && in_array($assignment->role->slug, $roles, true))
            ->map(fn (RoleAssignment $assignment) => (int) $assignment->office?->municipality_id)
            ->unique()
            ->all());
    }

    /**
     * IDs of the barangays the user represents as a barangay official.
     *
     * @return list<int>
     */
    public function representedBarangayIds(): array
    {
        return array_values($this->assignments()
            ->filter(fn (RoleAssignment $assignment) => $assignment->barangay_id !== null
                && $assignment->role->slug === RoleSlug::BarangayOfficial)
            ->map(fn (RoleAssignment $assignment) => (int) $assignment->barangay_id)
            ->unique()
            ->all());
    }

    public function representsBarangay(?int $barangayId): bool
    {
        return $barangayId !== null && in_array($barangayId, $this->representedBarangayIds(), true);
    }

    /**
     * @return list<int>
     */
    public function districtIdsFor(RoleSlug ...$roles): array
    {
        return array_values($this->assignments()
            ->filter(fn (RoleAssignment $assignment) => $assignment->district_id !== null
                && in_array($assignment->role->slug, $roles, true))
            ->map(fn (RoleAssignment $assignment) => (int) $assignment->district_id)
            ->unique()
            ->all());
    }

    public function assignRole(
        RoleSlug $slug,
        ?MenroOffice $office = null,
        ?District $district = null,
        ?User $assignedBy = null,
        ?Barangay $barangay = null,
    ): RoleAssignment {
        $assignment = $this->roleAssignments()->firstOrCreate([
            'role_id' => Role::for($slug)->id,
            'menro_office_id' => $slug->isOfficeRole() ? $office?->id : null,
            'district_id' => $slug === RoleSlug::DistrictAdmin ? $district?->id : null,
            'barangay_id' => $slug === RoleSlug::BarangayOfficial ? $barangay?->id : null,
        ], [
            'assigned_by_id' => $assignedBy?->id,
        ]);

        $this->unsetRelation('roleAssignments');

        return $assignment;
    }

    /**
     * Name shown on public leaderboards: first name and last initial.
     */
    public function publicName(): string
    {
        $parts = preg_split('/\s+/', trim($this->name)) ?: [];
        $first = $parts[0] ?? 'Resident';

        if (count($parts) < 2) {
            return $first;
        }

        return $first.' '.Str::upper(Str::substr((string) end($parts), 0, 1)).'.';
    }
}
