<?php

namespace App\Http\Requests\Api\V1\Admin;

use App\Permissions\V1\Abilities;
use App\Support\SettingsRegistry;
use Illuminate\Auth\Access\Response;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;

/**
 * Validates POST /admin/settings/reset: one settings group back to its defaults.
 */
class ResetSystemSettingsRequest extends FormRequest
{
    public function authorize(): Response
    {
        return Gate::inspect(Abilities::ManagePlatform);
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
