<?php

namespace App\Http\Requests\Api\V1\Auth;

use App\Http\Requests\Api\V1\ApiRequest;
use App\Rules\TurnstileToken;
use Illuminate\Contracts\Validation\ValidationRule;

class ForgotPasswordRequest extends ApiRequest
{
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
            'email' => ['required', 'string', 'email', 'max:255'],
            'captcha_token' => TurnstileToken::rules(),
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'captcha_token.required' => 'Complete the check that you are human.',
        ];
    }
}
