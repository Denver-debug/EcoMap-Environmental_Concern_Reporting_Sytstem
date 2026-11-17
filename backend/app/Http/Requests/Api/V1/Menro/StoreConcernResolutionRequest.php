<?php

namespace App\Http\Requests\Api\V1\Menro;

use App\Http\Requests\Api\V1\Concerns\ValidatesEvidencePhotos;
use Illuminate\Contracts\Validation\ValidationRule;

/**
 * Validates POST /menro/concerns/{concern}/resolution: the completion
 * report, with photo evidence unless configured otherwise.
 */
class StoreConcernResolutionRequest extends ConcernActionRequest
{
    use ValidatesEvidencePhotos;

    protected ?string $ability = 'respond';

    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'description' => ['required', 'string', 'min:10', 'max:2000'],
            'evidence_confirmed' => ['accepted'],
            'location_confirmed' => ['accepted'],
            ...$this->photoRules((bool) config('ecomap.resolution_requires_evidence', true)),
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'evidence_confirmed.accepted' => 'Confirm that the evidence shows the completed work.',
            'location_confirmed.accepted' => 'Confirm the location and completion details.',
            'photos.required' => 'Attach at least one photo showing the completed work.',
            ...$this->photoMessages(),
        ];
    }
}
