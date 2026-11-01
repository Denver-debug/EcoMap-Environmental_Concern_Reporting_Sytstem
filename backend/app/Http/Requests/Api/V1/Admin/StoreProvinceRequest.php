<?php

namespace App\Http\Requests\Api\V1\Admin;

use App\Permissions\V1\Abilities;
use Illuminate\Auth\Access\Response;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;

/**
 * Validates POST /admin/provinces.
 */
class StoreProvinceRequest extends FormRequest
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
            'name' => ['required', 'string', 'max:100', Rule::unique('provinces', 'name')],
            'region' => ['nullable', 'string', 'max:100'],
        ];
    }
}
