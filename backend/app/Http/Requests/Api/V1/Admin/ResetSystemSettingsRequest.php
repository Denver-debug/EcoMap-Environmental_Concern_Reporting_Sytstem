<?php

namespace App\Http\Requests\Api\V1\Admin;

use App\Http\Requests\Api\V1\ApiRequest;
use App\Permissions\V1\Abilities;
use App\Support\SettingsRegistry;
use Illuminate\Auth\Access\Response;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;

/**
 * Validates POST /admin/settings/reset: one settings group back to its defaults.
 */
class ResetSystemSettingsRequest extends ApiRequest
{
    public function authorize(): Response
    {
        return Gate::inspect(Abilities::ManagePlatform);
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
            'group' => ['required', Rule::in(SettingsRegistry::groups())],
        ];
    }
}
