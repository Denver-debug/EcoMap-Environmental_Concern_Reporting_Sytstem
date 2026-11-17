<?php

namespace App\Http\Requests\Api\V1\Admin;

use App\Enums\RoleSlug;
use App\Http\Requests\Api\V1\ApiRequest;
use App\Permissions\V1\Abilities;
use Illuminate\Auth\Access\Response;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;

/**
 * Validates POST /admin/users/{user}/roles. Escalation guards run in
 * RoleAssignmentService once the role and scope are known.
 */
class StoreRoleAssignmentRequest extends ApiRequest
{
    public function authorize(): Response
    {
        return Gate::inspect(Abilities::ManageOffice);
    }

    /**
     * Accounts, roles, and platform settings: a recent sign-in or password confirmation is needed.
     */
    protected function requiresRecentConfirmation(): bool
    {
        return true;
    }

    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'role' => ['required', Rule::enum(RoleSlug::class)],
            'menro_office_id' => ['nullable', 'integer', 'exists:menro_offices,id'],
            'district_id' => ['nullable', 'integer', 'exists:districts,id'],
        ];
    }
}
