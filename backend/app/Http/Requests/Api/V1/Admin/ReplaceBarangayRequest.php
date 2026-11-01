<?php

namespace App\Http\Requests\Api\V1\Admin;

use App\Models\Barangay;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Validation\Rule;

/**
 * Validates PUT /admin/barangays/{barangay}.
 */
class ReplaceBarangayRequest extends BaseBarangayRequest
{
    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        /** @var Barangay $barangay */
        $barangay = $this->route('barangay');

        return [
            'name' => ['required', 'string', 'max:120', Rule::unique('barangays', 'name')->where('municipality_id', $barangay->municipality_id)->ignore($barangay->id)],
            'psgc_code' => ['nullable', 'string', 'max:20', Rule::unique('barangays', 'psgc_code')->ignore($barangay->id)],
            'centroid_lat' => ['nullable', 'numeric', 'between:-90,90', 'required_with:centroid_lng'],
            'centroid_lng' => ['nullable', 'numeric', 'between:-180,180', 'required_with:centroid_lat'],
            'is_active' => ['required', 'boolean'],
            'boundary_geojson' => ['nullable', 'string', 'max:2000000'],
        ];
    }
}
