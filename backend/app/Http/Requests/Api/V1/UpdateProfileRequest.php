<?php

namespace App\Http\Requests\Api\V1;

use App\Http\Requests\Api\V1\Concerns\ValidatesCommunityLocation;
use App\Models\User;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Validation\Rule;

class UpdateProfileRequest extends ApiRequest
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
        // Null-safe so documentation tools can read the rules while no one is signed in.
        $user = $this->user();

        return [
            'name' => ['required', 'string', 'max:120'],
            // Changed through POST /profile/email, which confirms the new address first.
            'email' => ['sometimes', 'string', Rule::in(array_filter([$user instanceof User ? $user->email : null]))],
            'phone' => ['nullable', 'string', 'max:40', 'regex:/^[0-9+\-\s()]{7,40}$/'],
            ...$this->communityLocationRules(municipalityRequired: false),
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
            'email.in' => 'Use "Change email" to move your account to another address; the new address confirms it first.',
        ];
    }
}
