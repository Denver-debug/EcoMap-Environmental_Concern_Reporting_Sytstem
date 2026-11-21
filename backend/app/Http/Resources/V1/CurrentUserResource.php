<?php

namespace App\Http\Resources\V1;

use App\Enums\RoleSlug;
use App\Models\Municipality;
use App\Models\RoleAssignment;
use App\Models\User;
use App\Permissions\V1\Abilities;
use App\Services\Jurisdiction;
use App\Services\TwoFactor;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * The authenticated user with the role context the SPA needs to build its
 * navigation. These flags drive the interface only; every endpoint
 * enforces authorization on the server.
 *
 * @mixin User
 */
class CurrentUserResource extends JsonResource
{
    /**
     * Only the columns this resource reads, so boundary geometry is never
     * loaded on the request every page makes.
     *
     * @var list<string>
     */
    public const RELATIONS = ['municipality:id,name,slug,timezone,is_demo', 'barangay:id,name'];

    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        $jurisdiction = app(Jurisdiction::class);
        $isPersonnel = $this->hasRole(RoleSlug::SystemAdmin, RoleSlug::MenroAdmin, RoleSlug::MenroStaff);
        $canViewAnalytics = $isPersonnel || $this->hasRole(RoleSlug::DistrictAdmin);

        return [
            'id' => $this->id,
            'name' => $this->name,
            'email' => $this->email,
            // A new address waiting for its confirmation link; null when none.
            'pending_email' => $this->pending_email,
            'phone' => $this->phone,
            'status' => $this->status->value,
            'is_demo' => $this->is_demo,
            // Unverified residents can browse but not report or join challenges.
            'email_verified' => $this->hasVerifiedEmail(),
            // false for accounts that so far sign in only with Google.
            'has_password' => $this->hasPassword(),
            'google_linked' => $this->google_id !== null,
            // Authenticator app codes at sign-in; staff must turn this on when required.
            'two_factor_enabled' => $this->hasTwoFactorEnabled(),
            'two_factor_required' => app(TwoFactor::class)->requiredFor($this->resource),
            'avatar_url' => $this->avatar_url,
            // false until a resident who signed up with Google picks a municipality.
            'profile_complete' => $this->hasCompleteProfile(),
            // null: follow the platform default appearance.
            'appearance' => $this->appearance?->value,
            // Areas whose first-visit walkthrough was finished or skipped.
            'completed_tours' => $this->completed_tours ?? [],
            'municipality' => $this->municipality ? [
                'id' => $this->municipality->id,
                'name' => $this->municipality->name,
                'slug' => $this->municipality->slug,
                'timezone' => $this->municipality->timezone,
                'is_demo' => $this->municipality->is_demo,
            ] : null,
            'barangay' => $this->barangay ? ['id' => $this->barangay->id, 'name' => $this->barangay->name] : null,
            'roles' => $this->assignments()->map(fn (RoleAssignment $assignment) => [
                'slug' => $assignment->role->slug->value,
                'label' => $assignment->role->slug->label(),
                'office' => $assignment->office ? [
                    'id' => $assignment->office->id,
                    'name' => $assignment->office->name,
                    'municipality_id' => $assignment->office->municipality_id,
                ] : null,
                'district_id' => $assignment->district_id,
                'barangay' => $assignment->barangay ? ['id' => $assignment->barangay->id, 'name' => $assignment->barangay->name, 'municipality_id' => $assignment->barangay->municipality_id] : null,
            ])->values()->all(),
            // Barangays this account speaks for as a barangay official.
            'represented_barangays' => $this->assignments()
                ->filter(fn (RoleAssignment $assignment) => $assignment->role->slug === RoleSlug::BarangayOfficial && $assignment->barangay !== null)
                ->map(fn (RoleAssignment $assignment) => ['id' => $assignment->barangay->id, 'name' => $assignment->barangay->name, 'municipality_id' => $assignment->barangay->municipality_id])
                ->unique('id')
                ->values()
                ->all(),
            'abilities' => Abilities::forUser($this->resource),
            'home' => $this->homeArea(),
            // Initial deployment office, preselected for platform-wide users.
            'default_municipality_id' => Municipality::query()->where('slug', config('ecomap.default_municipality_slug'))->value('id'),
            'staff_municipalities' => $isPersonnel
                ? $this->municipalitySummaries($jurisdiction->officeMunicipalityIds($this->resource))
                : [],
            'analytics_municipalities' => $canViewAnalytics
                ? $this->municipalitySummaries($jurisdiction->analyticsMunicipalityIds($this->resource))
                : [],
        ];
    }

    private function homeArea(): string
    {
        return match (true) {
            $this->isSystemAdmin() => 'admin',
            $this->hasRole(RoleSlug::MenroAdmin, RoleSlug::MenroStaff) => 'menro',
            $this->hasRole(RoleSlug::DistrictAdmin) => 'district',
            default => 'community',
        };
    }

    /**
     * @param  list<int>|null  $ids  null means every active municipality
     * @return list<array<string, mixed>>
     */
    private function municipalitySummaries(?array $ids): array
    {
        $query = Municipality::query()->orderBy('name');

        if ($ids === null) {
            $query->active();
        } else {
            $query->whereIn('id', $ids);
        }

        return array_values($query->get(['id', 'name', 'slug', 'timezone', 'is_demo', 'is_active'])
            ->map(fn (Municipality $municipality) => [
                'id' => $municipality->id,
                'name' => $municipality->name,
                'slug' => $municipality->slug,
                'timezone' => $municipality->timezone,
                'is_demo' => $municipality->is_demo,
                'is_active' => $municipality->is_active,
            ])->all());
    }
}
