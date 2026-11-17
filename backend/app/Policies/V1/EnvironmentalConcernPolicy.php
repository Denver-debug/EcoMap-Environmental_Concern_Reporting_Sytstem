<?php

namespace App\Policies\V1;

use App\Models\EnvironmentalConcern;
use App\Models\User;
use App\Services\Jurisdiction;

class EnvironmentalConcernPolicy
{
    public function __construct(private readonly Jurisdiction $jurisdiction) {}

    public function view(User $user, EnvironmentalConcern $concern): bool
    {
        return $this->jurisdiction->canViewConcern($user, $concern);
    }

    /**
     * Internal notes, assignment details, and response-only evidence.
     */
    public function viewInternal(User $user, EnvironmentalConcern $concern): bool
    {
        return $this->jurisdiction->isPersonnelFor($user, $concern);
    }

    /**
     * Reporter contact details are limited to the municipality's administrators.
     */
    public function viewReporterContact(User $user, EnvironmentalConcern $concern): bool
    {
        return $this->jurisdiction->canManageConcern($user, $concern);
    }

    /**
     * Verify, reject, mark duplicate, assign, prioritise, and reopen.
     */
    public function manage(User $user, EnvironmentalConcern $concern): bool
    {
        return $this->jurisdiction->canManageConcern($user, $concern);
    }

    /**
     * Record responses, start work, and resolve.
     */
    public function respond(User $user, EnvironmentalConcern $concern): bool
    {
        return $this->jurisdiction->canRespondToConcern($user, $concern);
    }

    /**
     * Road directions to the report: the municipality's administrators and
     * the staff member currently assigned to it. Staff who were assigned
     * earlier keep read access but no longer need to travel there.
     */
    public function navigate(User $user, EnvironmentalConcern $concern): bool
    {
        return $this->manage($user, $concern) || $this->respond($user, $concern);
    }
}
