<?php

namespace App\Http\Requests\Api\V1\Menro;

use App\Enums\ResponseVisibility;
use App\Http\Requests\Api\V1\Concerns\ValidatesEvidencePhotos;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Validation\Rule;

/**
 * Validates POST /menro/concerns/{concern}/responses: a field update with
 * optional photos.
 */
class StoreConcernResponseRequest extends ConcernActionRequest
{
    use ValidatesEvidencePhotos;

    protected ?string $ability = 'respond';

    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'notes' => ['required', 'string', 'min:5', 'max:2000'],
            'visibility' => ['required', Rule::enum(ResponseVisibility::class)],
            'start_work' => ['sometimes', 'boolean'],
            ...$this->photoRules(),
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return $this->photoMessages();
    }
}
