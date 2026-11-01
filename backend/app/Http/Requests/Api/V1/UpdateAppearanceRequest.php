<?php

namespace App\Http\Requests\Api\V1;

use App\Enums\Appearance;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * Validates PATCH /profile/appearance: light, dark, or null to follow the device.
 */
class UpdateAppearanceRequest extends FormRequest
{
    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'appearance' => ['present', 'nullable', Rule::enum(Appearance::class)],
        ];
    }
}
