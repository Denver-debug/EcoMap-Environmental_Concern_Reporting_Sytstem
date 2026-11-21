<?php

namespace App\Http\Requests\Api\V1\Admin;

use App\Enums\RoleSlug;
use App\Http\Requests\Api\V1\ApiRequest;
use App\Models\User;
use App\Permissions\V1\Abilities;
use App\Services\SystemSettings;
use Illuminate\Auth\Access\Response;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;

/**
 * Validates POST /admin/users. Whether the actor may grant the requested
 * role is checked after validation, because it needs the validated role.
 */
class StoreUserRequest extends ApiRequest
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
            'name' => ['required', 'string', 'max:120'],
            'email' => ['required', 'string', 'lowercase', 'email', 'max:255', Rule::unique(User::class)],
            'phone' => ['nullable', 'string', 'max:40'],
            // The person chooses their own password from the invitation email.
            'password' => ['prohibited'],
            // Residents report to the MENRO office of their municipality, so it must be one EcoMap serves.
            'municipality_id' => [
                Rule::requiredIf(in_array($this->input('role'), [RoleSlug::Community->value, RoleSlug::BarangayOfficial->value], true)),
                'nullable',
                'integer',
                Rule::exists('municipalities', 'id')->where('is_active', true),
            ],
            // A barangay official's account represents its barangay.
            'barangay_id' => [
                Rule::requiredIf($this->input('role') === RoleSlug::BarangayOfficial->value),
                'nullable',
                'integer',
                Rule::exists('barangays', 'id')
                    ->where('municipality_id', $this->integer('municipality_id'))
                    ->where('is_active', true),
            ],
            'role' => ['required', Rule::enum(RoleSlug::class)],
            'menro_office_id' => ['nullable', 'integer', 'exists:menro_offices,id'],
            'district_id' => ['nullable', 'integer', 'exists:districts,id'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'password.prohibited' => 'Administrators do not choose passwords. The person sets their own from the invitation email.',
            'municipality_id.required' => 'Choose the municipality this resident lives in.',
            'barangay_id.required' => 'Choose the barangay this account represents.',
            'municipality_id.exists' => 'Choose a municipality that is currently served by '.app(SystemSettings::class)->get('branding.name').'.',
            'barangay_id.exists' => 'Choose a barangay within the selected municipality.',
        ];
    }
}
