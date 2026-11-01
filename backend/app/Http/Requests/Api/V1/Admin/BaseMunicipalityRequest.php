<?php

namespace App\Http\Requests\Api\V1\Admin;

use App\Models\Municipality;
use App\Permissions\V1\Abilities;
use Illuminate\Auth\Access\Response;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;

/**
 * Shared by onboarding and replacing a municipality with its MENRO office.
 */
class BaseMunicipalityRequest extends FormRequest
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
        $municipality = $this->route('municipality');
        $ignore = $municipality instanceof Municipality ? $municipality->id : null;

        return [
            'province_id' => ['required', 'integer', 'exists:provinces,id'],
            'district_id' => ['nullable', 'integer', Rule::exists('districts', 'id')->where('province_id', $this->integer('province_id'))],
            'name' => [
                'required', 'string', 'max:120',
                Rule::unique('municipalities', 'name')->where('province_id', $this->integer('province_id'))->ignore($ignore),
            ],
            'psgc_code' => ['nullable', 'string', 'max:20', Rule::unique('municipalities', 'psgc_code')->ignore($ignore)],
            'timezone' => ['required', 'timezone:all'],
            'center_lat' => ['nullable', 'numeric', 'between:-90,90', 'required_with:center_lng'],
            'center_lng' => ['nullable', 'numeric', 'between:-180,180', 'required_with:center_lat'],
            'default_zoom' => ['required', 'integer', 'between:5,18'],
            'is_active' => ['required', 'boolean'],
            'is_demo' => ['sometimes', 'boolean'],
            'office' => ['required', 'array'],
            'office.name' => ['required', 'string', 'max:160'],
            'office.email' => ['nullable', 'email', 'max:255'],
            'office.phone' => ['nullable', 'string', 'max:40'],
            'office.address' => ['nullable', 'string', 'max:255'],
            'barangays' => ['nullable', 'array', 'max:200'],
            'barangays.*' => ['string', 'max:120'],
        ];
    }

    /**
     * The validated input mapped to municipalities table columns.
     *
     * @return array<string, mixed>
     */
    public function municipalityAttributes(): array
    {
        $validated = $this->validated();

        return [
            'province_id' => $validated['province_id'],
            'district_id' => $validated['district_id'] ?? null,
            'name' => $validated['name'],
            'psgc_code' => $validated['psgc_code'] ?? null,
            'timezone' => $validated['timezone'],
            'center_lat' => $validated['center_lat'] ?? null,
            'center_lng' => $validated['center_lng'] ?? null,
            'default_zoom' => $validated['default_zoom'],
            'is_active' => (bool) $validated['is_active'],
            'is_demo' => (bool) ($validated['is_demo'] ?? false),
        ];
    }
}
