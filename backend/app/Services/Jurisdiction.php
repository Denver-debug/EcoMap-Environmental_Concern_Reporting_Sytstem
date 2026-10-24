<?php

namespace App\Services;

use App\Enums\RoleSlug;
use App\Models\EnvironmentalConcern;
use App\Models\Municipality;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;

/**
 * Single source of truth for which municipalities and reports a user may
 * reach. Every scoped query and policy goes through this class so tenant
 * isolation is enforced consistently on the server.
 */
class Jurisdiction
{
    /**
     * Municipalities the user administers as a MENRO administrator.
     * Null means unrestricted (system administrator).
     *
     * @return list<int>|null
     */
    public function managedMunicipalityIds(User $user): ?array
    {
        if ($user->isSystemAdmin()) {
            return null;
        }

        return $user->officeMunicipalityIdsFor(RoleSlug::MenroAdmin);
    }

    /**
     * Municipalities where the user works as MENRO administrator or staff.
     *
     * @return list<int>|null
     */
    public function officeMunicipalityIds(User $user): ?array
    {
        if ($user->isSystemAdmin()) {
            return null;
        }

        return $user->officeMunicipalityIdsFor(RoleSlug::MenroAdmin, RoleSlug::MenroStaff);
    }

    /**
     * Municipalities whose aggregate statistics the user may view. District
     * administrators receive the municipalities within their districts.
     *
     * @return list<int>|null
     */
    public function analyticsMunicipalityIds(User $user): ?array
    {
        if ($user->isSystemAdmin()) {
            return null;
        }

        $ids = $user->officeMunicipalityIdsFor(RoleSlug::MenroAdmin, RoleSlug::MenroStaff);
        $districtIds = $user->districtIdsFor(RoleSlug::DistrictAdmin);

        if ($districtIds !== []) {
            $ids = array_merge(
                $ids,
                Municipality::query()->whereIn('district_id', $districtIds)->pluck('id')->map(fn ($id) => (int) $id)->all(),
            );
        }

        return array_values(array_unique($ids));
    }

    public function managesMunicipality(User $user, ?int $municipalityId): bool
    {
        return $municipalityId !== null && $this->allows($this->managedMunicipalityIds($user), $municipalityId);
    }

    public function worksInMunicipality(User $user, ?int $municipalityId): bool
    {
        return $municipalityId !== null && $this->allows($this->officeMunicipalityIds($user), $municipalityId);
    }

    public function canViewAnalyticsFor(User $user, ?int $municipalityId): bool
    {
        return $municipalityId !== null && $this->allows($this->analyticsMunicipalityIds($user), $municipalityId);
    }

    /**
     * Constrain a report query to records the user may open:
     *  - system administrators: every report
     *  - MENRO administrators: every report in their municipalities
     *  - MENRO staff: reports currently or previously assigned to them
     *  - everyone: their own submissions
     *
     * @param  Builder<EnvironmentalConcern>  $query
     */
    public function scopeConcerns(Builder $query, User $user): void
    {
        if ($user->isSystemAdmin()) {
            return;
        }

        $managed = $user->officeMunicipalityIdsFor(RoleSlug::MenroAdmin);
        $staffed = $user->officeMunicipalityIdsFor(RoleSlug::MenroStaff);

        $query->where(function (Builder $scoped) use ($user, $managed, $staffed) {
            $scoped->where('reporter_id', $user->id);

            if ($managed !== []) {
                $scoped->orWhereIn('municipality_id', $managed);
            }

            if ($staffed !== []) {
                $scoped->orWhere(function (Builder $assigned) use ($user, $staffed) {
                    $assigned->whereIn('municipality_id', $staffed)
                        ->where(function (Builder $mine) use ($user) {
                            $mine->where('assigned_to_id', $user->id)
                                ->orWhereHas('assignments', fn (Builder $history) => $history->where('assigned_to_id', $user->id));
                        });
                });
            }
        });
    }

    /**
     * Instance-level counterpart of {@see scopeConcerns()}.
     */
    public function canViewConcern(User $user, EnvironmentalConcern $concern): bool
    {
        return $concern->reporter_id === $user->id || $this->isPersonnelFor($user, $concern);
    }

    /**
     * MENRO personnel with a working relationship to the report: system
     * administrators, the municipality's administrators, and staff who are or
     * were assigned to it. Personnel may see internal notes and evidence.
     */
    public function isPersonnelFor(User $user, EnvironmentalConcern $concern): bool
    {
        if ($this->managesMunicipality($user, $concern->municipality_id)) {
            return true;
        }

        if (! in_array($concern->municipality_id, $user->officeMunicipalityIdsFor(RoleSlug::MenroStaff), true)) {
            return false;
        }

        return $concern->assigned_to_id === $user->id
            || $concern->assignments()->where('assigned_to_id', $user->id)->exists();
    }

    /**
     * Verification, rejection, assignment, priority, and reopening.
     */
    public function canManageConcern(User $user, EnvironmentalConcern $concern): bool
    {
        return $this->managesMunicipality($user, $concern->municipality_id);
    }

    /**
     * Recording responses, starting work, and resolving: administrators of
     * the municipality, or the staff member currently assigned.
     */
    public function canRespondToConcern(User $user, EnvironmentalConcern $concern): bool
    {
        if ($this->managesMunicipality($user, $concern->municipality_id)) {
            return true;
        }

        return $concern->assigned_to_id === $user->id
            && in_array($concern->municipality_id, $user->officeMunicipalityIdsFor(RoleSlug::MenroStaff), true);
    }

    /**
     * Restrict a query on a municipality-owned table to the given scope.
     *
     * @template TModel of \Illuminate\Database\Eloquent\Model
     *
     * @param  Builder<TModel>  $query
     * @param  list<int>|null  $municipalityIds
     */
    public function restrictToMunicipalities(Builder $query, ?array $municipalityIds, string $column = 'municipality_id'): void
    {
        if ($municipalityIds !== null) {
            $query->whereIn($column, $municipalityIds);
        }
    }

    /**
     * Pick the municipality a staff view should show. A requested
     * municipality outside the user's scope is rejected by returning null.
     *
     * @param  list<int>|null  $allowed
     */
    public function resolveMunicipalityId(?array $allowed, ?int $requested): ?int
    {
        if ($requested !== null) {
            return $this->allows($allowed, $requested) ? $requested : null;
        }

        if ($allowed === null) {
            $default = Municipality::query()->where('slug', config('ecomap.default_municipality_slug'))->value('id')
                ?? Municipality::query()->active()->orderBy('name')->value('id');

            return $default !== null ? (int) $default : null;
        }

        return $allowed[0] ?? null;
    }

    /**
     * @param  list<int>|null  $allowed
     */
    private function allows(?array $allowed, int $municipalityId): bool
    {
        return $allowed === null || in_array($municipalityId, $allowed, true);
    }
}
