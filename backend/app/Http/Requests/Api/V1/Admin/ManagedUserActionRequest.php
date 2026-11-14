<?php

namespace App\Http\Requests\Api\V1\Admin;

use App\Http\Requests\Api\V1\ApiRequest;
use App\Models\User;
use Illuminate\Auth\Access\Response;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Support\Facades\Gate;

/**
 * An account action with no body, such as resending an invitation, sending
 * a password reset email, or resetting two-factor authentication. Allowed
 * to whoever may manage the account, after a recent confirmation.
 */
class ManagedUserActionRequest extends ApiRequest
{
    public function authorize(): Response
    {
        $account = $this->managedUser();

        return $account === null ? Response::denyAsNotFound() : Gate::inspect('manage', $account);
    }

    protected function requiresRecentConfirmation(): bool
    {
        return true;
    }

    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [];
    }

    /**
     * The account in the URL; null only when no route is bound (documentation tools).
     */
    public function managedUser(): ?User
    {
        $user = $this->route('user');

        return $user instanceof User ? $user : null;
    }
}
