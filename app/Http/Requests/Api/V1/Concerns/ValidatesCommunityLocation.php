<?php

namespace App\Http\Requests\Api\V1\Concerns;

use App\Services\SystemSettings;
use Illuminate\Validation\Rule;

trait ValidatesCommunityLocation
{
    /**
     * A served municipality and, optionally, one of its barangays.
     *
     * @return array<string, array<mixed>>
     */
    protected function communityLocationRules(bool $municipalityRequired): array
    {
        return [
            'municipality_id' => [$municipalityRequired ? 'required' : 'nullable', 'integer', Rule::exists('municipalities', 'id')->where('is_active', true)],
            'barangay_id' => [
                'nullable',
                'integer',
                Rule::exists('barangays', 'id')
                    ->where('municipality_id', $this->integer('municipality_id'))
                    ->where('is_active', true),
            ],
        ];
    }

    /**
     * @return array<string, string>
     */
    protected function communityLocationMessages(): array
    {
        return [
            'municipality_id.exists' => 'Choose a municipality that is currently served by '.app(SystemSettings::class)->get('branding.name').'.',
            'barangay_id.exists' => 'Choose a barangay within the selected municipality.',
        ];
    }
}
