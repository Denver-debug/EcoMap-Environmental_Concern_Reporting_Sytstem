<?php

namespace App\Services;

use App\Enums\RoleSlug;
use App\Models\Barangay;
use App\Models\District;
use App\Models\MenroOffice;
use App\Models\Role;
use App\Models\RoleAssignment;
use App\Models\User;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Validation\ValidationException;

/**
 * Grants and revokes roles with privilege-escalation guards:
 *  - system administrators may grant any role
 *  - MENRO administrators may grant only MENRO Staff in their office and
 *    Barangay Official for barangays of their municipality
 *  - nobody else may grant roles
 */
class RoleAssignmentService
{
    public function __construct(private readonly ActivityLogger $activity) {}

    public function canGrant(User $actor, RoleSlug $role, ?MenroOffice $office, ?Barangay $barangay = null): bool
    {
        if ($actor->isSystemAdmin()) {
            return true;
        }

        return match ($role) {
            RoleSlug::MenroStaff => $office !== null && in_array($office->id, $actor->officeIdsFor(RoleSlug::MenroAdmin), true),
            RoleSlug::BarangayOfficial => $barangay !== null && in_array($barangay->municipality_id, $actor->officeMunicipalityIdsFor(RoleSlug::MenroAdmin), true),
            default => false,
        };
    }

    /**
     * Whether the actor may edit the target's account details and status:
     * MENRO administrators manage their office's staff and their
     * municipality's barangay officials, never other administrators.
     */
    public function canManageUser(User $actor, User $target): bool
    {
        if ($actor->isSystemAdmin()) {
            return true;
        }

        $adminOffices = $actor->officeIdsFor(RoleSlug::MenroAdmin);

        if ($adminOffices === [] || $target->hasRole(RoleSlug::SystemAdmin, RoleSlug::DistrictAdmin, RoleSlug::MenroAdmin)) {
            return false;
        }

        if (array_intersect($target->officeIdsFor(RoleSlug::MenroStaff), $adminOffices) !== []) {
            return true;
        }

        $represented = $target->representedBarangayIds();

        return $represented !== [] && Barangay::query()
            ->whereKey($represented)
            ->whereIn('municipality_id', $actor->officeMunicipalityIdsFor(RoleSlug::MenroAdmin))
            ->exists();
    }

    public function grant(
        User $actor,
        User $target,
        RoleSlug $role,
        ?MenroOffice $office = null,
        ?District $district = null,
        ?Barangay $barangay = null,
    ): RoleAssignment {
        if ($role->isOfficeRole() && $office === null) {
            throw ValidationException::withMessages(['menro_office_id' => 'Choose the MENRO office for this role.']);
        }

        if ($role === RoleSlug::DistrictAdmin && $district === null) {
            throw ValidationException::withMessages(['district_id' => 'Choose the district for this role.']);
        }

        if ($role === RoleSlug::BarangayOfficial) {
            if ($barangay === null) {
                throw ValidationException::withMessages(['barangay_id' => 'Choose the barangay this account represents.']);
            }

            // The account takes part in that municipality's challenges and events.
            if ($target->municipality_id !== $barangay->municipality_id) {
                throw ValidationException::withMessages(['barangay_id' => 'A barangay official must belong to the municipality of the barangay they represent.']);
            }
        }

        if (! $this->canGrant($actor, $role, $office, $barangay)) {
            throw new AuthorizationException('You are not allowed to grant this role.');
        }

        $assignment = $target->assignRole($role, $office, $district, $actor, $barangay);

        if ($assignment->wasRecentlyCreated) {
            $this->activity->log('role.granted', $target, [
                'role' => $role->value,
                'menro_office_id' => $office?->id,
                'district_id' => $district?->id,
                'barangay_id' => $barangay?->id,
            ], $actor, $office->municipality_id ?? $barangay?->municipality_id);
        }

        return $assignment;
    }

    public function revoke(User $actor, RoleAssignment $assignment): void
    {
        $assignment->loadMissing(['role', 'office', 'barangay', 'user']);
        $role = $assignment->role->slug;

        if (! $this->canGrant($actor, $role, $assignment->office, $assignment->barangay)) {
            throw new AuthorizationException('You are not allowed to revoke this role.');
        }

        if ($role === RoleSlug::SystemAdmin) {
            if ($assignment->user_id === $actor->id) {
                throw ValidationException::withMessages(['role' => 'You cannot remove your own system administrator role.']);
            }

            $remaining = RoleAssignment::query()->where('role_id', $assignment->role_id)->where('id', '!=', $assignment->id)->count();

            if ($remaining === 0) {
                throw ValidationException::withMessages(['role' => 'At least one system administrator must remain.']);
            }
        }

        $assignment->delete();
        $assignment->user->unsetRelation('roleAssignments');

        $this->activity->log('role.revoked', $assignment->user, [
            'role' => $role->value,
            'menro_office_id' => $assignment->menro_office_id,
            'district_id' => $assignment->district_id,
            'barangay_id' => $assignment->barangay_id,
        ], $actor, $assignment->office->municipality_id ?? $assignment->barangay?->municipality_id);
    }
}
