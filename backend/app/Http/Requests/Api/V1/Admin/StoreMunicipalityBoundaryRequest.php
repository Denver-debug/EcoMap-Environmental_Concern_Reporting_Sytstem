<?php

namespace App\Http\Requests\Api\V1\Admin;

use App\Permissions\V1\Abilities;
use Illuminate\Auth\Access\Response;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Gate;

/**
 * Validates POST /admin/municipalities/{municipality}/boundary: GeoJSON
 * pasted as text or uploaded as a file.
 */
class StoreMunicipalityBoundaryRequest extends FormRequest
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
            'geojson' => ['required_without:file', 'nullable', 'string', 'max:5000000'],
            'file' => ['required_without:geojson', 'nullable', 'file', 'max:5120', 'mimetypes:application/json,application/geo+json,text/plain'],
            'source' => ['required', 'string', 'max:255'],
            'verified' => ['required', 'boolean'],
        ];
    }
}
