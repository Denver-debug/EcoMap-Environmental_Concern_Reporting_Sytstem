<?php

namespace App\Http\Requests\Api\V1;

use App\Enums\LocationSource;
use App\Http\Requests\Api\V1\Concerns\ValidatesEvidencePhotos;
use App\Models\Municipality;
use App\Services\GeoLocator;
use App\Services\SystemSettings;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

class StoreConcernRequest extends ApiRequest
{
    use ValidatesEvidencePhotos;

    /**
     * Any signed-in user may send it, for their own account.
     */
    public function authorize(): bool
    {
        return $this->user() !== null;
    }

    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        $settings = app(SystemSettings::class);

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
            'description' => ['required', 'string', 'min:'.(int) $settings->get('reports.min_description_length'), 'max:2000'],
            'location_description' => ['nullable', 'string', 'max:160'],
            'location_address' => ['nullable', 'string', 'max:255'],
            'latitude' => ['required', 'numeric', 'between:-90,90', 'required_with:longitude'],
            'longitude' => ['required', 'numeric', 'between:-180,180', 'required_with:latitude'],
            'location_source' => ['required', Rule::enum(LocationSource::class)],
            // Accuracy describes the device fix, so it is meaningless once the pin moves.
            'location_accuracy_m' => ['exclude_unless:location_source,gps', 'nullable', 'numeric', 'between:0,100000'],
            'accuracy_confirmed' => ['accepted'],
            ...$this->photoRules(
                (bool) $settings->get('reports.require_photo'),
                (int) $settings->get('reports.max_photos'),
                (int) $settings->get('reports.max_photo_mb') * 1024,
            ),
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'municipality_id.exists' => 'Choose a municipality that is currently served by '.app(SystemSettings::class)->get('branding.name').'.',
            'barangay_id.exists' => 'Choose a barangay within the selected municipality.',
            'concern_category_id.required' => 'Choose a concern category.',
            'description.min' => 'Describe the concern in at least :min characters so MENRO can verify it.',
            'latitude.required' => 'Set the location on the map or use your device location.',
            'longitude.required' => 'Set the location on the map or use your device location.',
            'latitude.between' => 'The latitude must be between -90 and 90 degrees.',
            'longitude.between' => 'The longitude must be between -180 and 180 degrees.',
            'accuracy_confirmed.accepted' => 'Confirm that the report is accurate before submitting.',
            'photos.required' => 'Attach at least one photo of the concern.',
            ...$this->photoMessages((int) app(SystemSettings::class)->get('reports.max_photo_mb') * 1024),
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
