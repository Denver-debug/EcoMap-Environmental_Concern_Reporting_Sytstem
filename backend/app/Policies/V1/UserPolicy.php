<?php

namespace App\Policies\V1;

use App\Models\User;
use App\Permissions\V1\Abilities;
use App\Services\RoleAssignmentService;
use Illuminate\Auth\Access\Response;

/**
 * Account administration. System administrators manage everyone; MENRO
 * administrators manage the staff of their own office. The escalation
 * rules live in RoleAssignmentService.
 */
class UserPolicy
{
    public function __construct(private readonly RoleAssignmentService $roles) {}

    /**
     * May the signed-in administrator view and edit this account?
     */
    public function manage(User $actor, User $account): Response
    {
        if (! $actor->can(Abilities::ManageOffice)) {
            return Response::deny();
        }

        return $this->roles->canManageUser($actor, $account)
            ? Response::allow()
            : Response::deny('You are not allowed to manage this account.');
    }
}
