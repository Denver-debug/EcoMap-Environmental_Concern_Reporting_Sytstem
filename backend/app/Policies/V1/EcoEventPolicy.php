<?php

namespace App\Policies\V1;

use App\Enums\EcoEventStatus;
use App\Models\EcoEvent;
use App\Models\User;
use App\Permissions\V1\Abilities;
use App\Services\Jurisdiction;

class EcoEventPolicy
{
    public function __construct(private readonly Jurisdiction $jurisdiction) {}

    /**
     * Access to event screens. MENRO staff see them too: they check
     * residents in at the event.
     */
    public function viewAny(User $user): bool
    {
        return Abilities::holds($user, Abilities::AccessMenro);
    }

    public function view(User $user, EcoEvent $event): bool
    {
        return $this->jurisdiction->worksInMunicipality($user, $event->municipality_id);
    }

    /**
     * Creating and editing are for MENRO administrators of the event's
     * municipality and system administrators.
     */
    public function create(User $user, ?int $municipalityId): bool
    {
        return $this->jurisdiction->managesMunicipality($user, $municipalityId);
    }

    public function update(User $user, EcoEvent $event): bool
    {
        return $this->jurisdiction->managesMunicipality($user, $event->municipality_id);
    }

    public function checkIn(User $user, EcoEvent $event): bool
    {
        return $this->view($user, $event);
    }

    /**
     * Community view and registration: published (or since cancelled)
     * events in the resident's municipality.
     */
    public function attend(User $user, EcoEvent $event): bool
    {
        return $event->status !== EcoEventStatus::Draft
            && $user->municipality_id !== null
            && $user->municipality_id === $event->municipality_id;
    }
}
