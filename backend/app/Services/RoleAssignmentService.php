<?php

namespace App\Services;

use App\Enums\RoleSlug;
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
 *  - MENRO administrators may grant only MENRO Staff, only in their office
 *  - nobody else may grant roles
 */
class RoleAssignmentService
{
    public function __construct(private readonly ActivityLogger $activity) {}

    public function canGrant(User $actor, RoleSlug $role, ?MenroOffice $office): bool
    {
        if ($actor->isSystemAdmin()) {
            return true;
        }

        return $role === RoleSlug::MenroStaff
            && $office !== null
            && in_array($office->id, $actor->officeIdsFor(RoleSlug::MenroAdmin), true);
    }

    /**
     * Whether the actor may edit the target's account details and status.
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

        return array_intersect($target->officeIdsFor(RoleSlug::MenroStaff), $adminOffices) !== [];
    }

    public function grant(User $actor, User $target, RoleSlug $role, ?MenroOffice $office = null, ?District $district = null): RoleAssignment
    {
        if ($role->isOfficeRole() && $office === null) {
            throw ValidationException::withMessages(['menro_office_id' => 'Choose the MENRO office for this role.']);
        }

        if ($role === RoleSlug::DistrictAdmin && $district === null) {
            throw ValidationException::withMessages(['district_id' => 'Choose the district for this role.']);
        }

        if (! $this->canGrant($actor, $role, $office)) {
            throw new AuthorizationException('You are not allowed to grant this role.');
        }

        $assignment = $target->assignRole($role, $office, $district, $actor);

        if ($assignment->wasRecentlyCreated) {
            $this->activity->log('role.granted', $target, [
                'role' => $role->value,
                'menro_office_id' => $office?->id,
                'district_id' => $district?->id,
            ], $actor, $office?->municipality_id);
        }

        return $assignment;
    }

    public function revoke(User $actor, RoleAssignment $assignment): void
    {
        $assignment->loadMissing(['role', 'office', 'user']);
        $role = $assignment->role->slug;

        if (! $this->canGrant($actor, $role, $assignment->office)) {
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
        ], $actor, $assignment->office?->municipality_id);
    }
}
