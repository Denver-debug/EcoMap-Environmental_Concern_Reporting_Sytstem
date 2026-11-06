<?php

namespace App\Http\Requests\Api\V1;

use App\Http\Requests\Api\V1\Concerns\ValidatesCommunityLocation;
use Illuminate\Contracts\Validation\ValidationRule;

/**
 * Validates PUT /profile/community: the municipality and barangay a
 * resident reports from, chosen after signing up with Google.
 */
class ReplaceCommunityRequest extends ApiRequest
{
    use ValidatesCommunityLocation;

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
        return [
            'name' => ['sometimes', 'required', 'string', 'max:120'],
            'phone' => ['nullable', 'string', 'max:40', 'regex:/^[0-9+\-\s()]{7,40}$/'],
            ...$this->communityLocationRules(municipalityRequired: true),
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            ...$this->communityLocationMessages(),
            'phone.regex' => 'Enter a valid contact number.',
        ];
    }
}
