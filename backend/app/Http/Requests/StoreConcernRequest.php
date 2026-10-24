<?php

namespace App\Http\Requests;

use App\Enums\LocationSource;
use App\Http\Requests\Concerns\ValidatesEvidencePhotos;
use App\Models\Municipality;
use App\Services\GeoLocator;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

class StoreConcernRequest extends FormRequest
{
    use ValidatesEvidencePhotos;

    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'municipality_id' => ['required', 'integer', Rule::exists('municipalities', 'id')->where('is_active', true)],
            'barangay_id' => [
                'nullable',
                'integer',
                Rule::exists('barangays', 'id')
                    ->where('municipality_id', $this->integer('municipality_id'))
                    ->where('is_active', true),
            ],
            'concern_category_id' => ['required', 'integer', Rule::exists('concern_categories', 'id')->where('is_active', true)],
            'description' => ['required', 'string', 'min:15', 'max:2000'],
            'location_description' => ['nullable', 'string', 'max:160'],
            'latitude' => ['required', 'numeric', 'between:-90,90'],
            'longitude' => ['required', 'numeric', 'between:-180,180'],
            'location_source' => ['required', Rule::enum(LocationSource::class)],
            'accuracy_confirmed' => ['accepted'],
            ...$this->photoRules(),
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'municipality_id.exists' => 'Choose a municipality that is currently served by EcoMap.',
            'barangay_id.exists' => 'Choose a barangay within the selected municipality.',
            'concern_category_id.required' => 'Choose a concern category.',
            'description.min' => 'Describe the concern in at least :min characters so MENRO can verify it.',
            'latitude.required' => 'Set the location on the map or use your device location.',
            'longitude.required' => 'Set the location on the map or use your device location.',
            'accuracy_confirmed.accepted' => 'Confirm that the report is accurate before submitting.',
            ...$this->photoMessages(),
        ];
    }

    /**
     * @return array<int, callable(Validator): void>
     */
    public function after(): array
    {
        return [
            function (Validator $validator) {
                if ($validator->errors()->hasAny(['municipality_id', 'latitude', 'longitude'])) {
                    return;
                }

                $municipality = Municipality::query()->find($this->integer('municipality_id'));

                if ($municipality !== null && ! app(GeoLocator::class)->withinCoverage($municipality, (float) $this->input('latitude'), (float) $this->input('longitude'))) {
                    $validator->errors()->add('latitude', sprintf('The selected location is outside the %s coverage area.', $municipality->name));
                }
            },
        ];
    }
}
