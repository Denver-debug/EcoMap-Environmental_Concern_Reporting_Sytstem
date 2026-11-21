<?php

namespace App\Services;

use App\Enums\RoleSlug;
use App\Enums\UserStatus;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;

/**
 * Looks up the active personnel of a municipality's MENRO office.
 */
class OfficeDirectory
{
    /**
     * @return Collection<int, User>
     */
    public function administrators(int $municipalityId): Collection
    {
        return $this->personnelQuery($municipalityId, [RoleSlug::MenroAdmin])->get();
    }

    /**
     * Staff and administrators who can be assigned reports.
     *
     * @return Collection<int, User>
     */
    public function assignable(int $municipalityId): Collection
    {
        return $this->personnelQuery($municipalityId, [RoleSlug::MenroStaff, RoleSlug::MenroAdmin])
            ->orderBy('name')
            ->get();
    }

    /**
     * Active accounts that represent any of the given barangays.
     *
     * @param  list<int>  $barangayIds
     * @return Collection<int, User>
     */
    public function barangayOfficials(array $barangayIds): Collection
    {
        return User::query()
            ->where('status', UserStatus::Active)
            ->whereHas('roleAssignments', fn (Builder $assignment) => $assignment
                ->whereIn('barangay_id', $barangayIds)
                ->whereHas('role', fn (Builder $role) => $role->where('slug', RoleSlug::BarangayOfficial)))
            ->get();
    }

    /**
     * @param  list<RoleSlug>  $roles
     * @return Builder<User>
     */
    private function personnelQuery(int $municipalityId, array $roles): Builder
    {
        return User::query()
            ->where('status', UserStatus::Active)
            ->whereHas('roleAssignments', function (Builder $assignment) use ($municipalityId, $roles) {
                $assignment->whereHas('role', fn (Builder $role) => $role->whereIn('slug', array_map(fn (RoleSlug $slug) => $slug->value, $roles)))
                    ->whereHas('office', fn (Builder $office) => $office->where('municipality_id', $municipalityId)->where('is_active', true));
            });
    }
}
