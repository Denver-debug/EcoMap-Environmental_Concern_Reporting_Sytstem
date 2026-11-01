<?php

namespace App\Http\Requests\Api\V1\Admin;

use Illuminate\Contracts\Validation\ValidationRule;

/**
 * Validates POST /admin/municipalities/{municipality}/barangays: one name or a list.
 */
class StoreBarangayRequest extends BaseBarangayRequest
{
    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'names' => ['required', 'array', 'min:1', 'max:200'],
            'names.*' => ['required', 'string', 'max:120'],
        ];
    }
}
