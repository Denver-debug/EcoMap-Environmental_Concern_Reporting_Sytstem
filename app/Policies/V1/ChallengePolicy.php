<?php

namespace App\Policies\V1;

use App\Enums\ChallengeScope;
use App\Enums\ChallengeStatus;
use App\Enums\RoleSlug;
use App\Models\Challenge;
use App\Models\User;
use App\Services\Jurisdiction;

class ChallengePolicy
{
    public function __construct(private readonly Jurisdiction $jurisdiction) {}

    /**
     * Access to challenge management screens.
     */
    public function viewAny(User $user): bool
    {
        return $user->hasRole(RoleSlug::SystemAdmin, RoleSlug::MenroAdmin);
    }

    /**
     * Management view. MENRO administrators can read platform challenges
     * and their own municipality's challenges.
     */
    public function view(User $user, Challenge $challenge): bool
    {
        if ($user->isSystemAdmin()) {
            return true;
        }

        return $user->hasRole(RoleSlug::MenroAdmin)
            && ($challenge->scope === ChallengeScope::Platform || $this->jurisdiction->managesMunicipality($user, $challenge->municipality_id));
    }

    /**
     * Creating for a given scope: platform challenges are reserved for
     * system administrators; MENRO administrators create only for their
     * municipality.
     */
    public function create(User $user, ChallengeScope $scope, ?int $municipalityId): bool
    {
        if ($user->isSystemAdmin()) {
            return true;
        }

        return $scope !== ChallengeScope::Platform && $this->jurisdiction->managesMunicipality($user, $municipalityId);
    }

    public function update(User $user, Challenge $challenge): bool
    {
        if ($user->isSystemAdmin()) {
            return true;
        }

        return $challenge->scope !== ChallengeScope::Platform
            && $this->jurisdiction->managesMunicipality($user, $challenge->municipality_id);
    }

    /**
     * Community view and enrollment: published challenges open to the
     * user's municipality.
     */
    public function participate(User $user, Challenge $challenge): bool
    {
        if (! in_array($challenge->status, ChallengeStatus::participantVisible(), true)) {
            return false;
        }

        return $challenge->scope === ChallengeScope::Platform
            || ($user->municipality_id !== null && $user->municipality_id === $challenge->municipality_id);
    }
}
