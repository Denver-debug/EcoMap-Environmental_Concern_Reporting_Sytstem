<?php

namespace App\Http\Requests\Api\V1\Auth;

use App\Http\Requests\Api\V1\ApiRequest;
use App\Http\Requests\Api\V1\Concerns\ValidatesCommunityLocation;
use App\Models\User;
use App\Rules\TurnstileToken;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Password;

class RegisterRequest extends ApiRequest
{
    use ValidatesCommunityLocation;

    /**
     * Public endpoint: anyone may send it.
     */
    public function authorize(): bool
    {
        return true;
    }

    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'name' => ['required', 'string', 'max:120'],
            'email' => ['required', 'string', 'lowercase', 'email', 'max:255', Rule::unique(User::class)],
            'phone' => ['nullable', 'string', 'max:40', 'regex:/^[0-9+\-\s()]{7,40}$/'],
            'password' => ['required', 'confirmed', Password::defaults()],
            'captcha_token' => TurnstileToken::rules(),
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
            'captcha_token.required' => 'Complete the check that you are human.',
        ];
    }
}
