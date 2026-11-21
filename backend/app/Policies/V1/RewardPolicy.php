<?php

namespace App\Policies\V1;

use App\Models\Reward;
use App\Models\RewardRedemption;
use App\Models\User;
use App\Permissions\V1\Abilities;
use App\Services\Jurisdiction;

class RewardPolicy
{
    public function __construct(private readonly Jurisdiction $jurisdiction) {}

    /**
     * Access to reward screens. MENRO staff see them too: they hand
     * rewards over.
     */
    public function viewAny(User $user): bool
    {
        return Abilities::holds($user, Abilities::AccessMenro);
    }

    public function view(User $user, Reward $reward): bool
    {
        return $this->jurisdiction->worksInMunicipality($user, $reward->municipality_id);
    }

    /**
     * The catalog is for MENRO administrators of the municipality and
     * system administrators.
     */
    public function create(User $user, ?int $municipalityId): bool
    {
        return $this->jurisdiction->managesMunicipality($user, $municipalityId);
    }

    public function update(User $user, Reward $reward): bool
    {
        return $this->jurisdiction->managesMunicipality($user, $reward->municipality_id);
    }

    /**
     * Handing a reward over: any MENRO personnel of the municipality.
     */
    public function claim(User $user, RewardRedemption $redemption): bool
    {
        return $this->jurisdiction->worksInMunicipality($user, $redemption->municipality_id);
    }

    /**
     * Cancelling someone's redemption refunds points, so it is for
     * administrators only.
     */
    public function cancelRedemption(User $user, RewardRedemption $redemption): bool
    {
        return $this->jurisdiction->managesMunicipality($user, $redemption->municipality_id);
    }

    /**
     * Community catalog: rewards of the resident's own municipality.
     */
    public function browse(User $user, Reward $reward): bool
    {
        return $user->municipality_id !== null && $user->municipality_id === $reward->municipality_id;
    }
}
