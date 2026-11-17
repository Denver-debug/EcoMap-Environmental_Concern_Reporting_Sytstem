<?php

namespace App\Http\Requests\Api\V1\Auth;

use App\Http\Requests\Api\V1\ApiRequest;
use Illuminate\Contracts\Validation\ValidationRule;

/**
 * Validates POST /auth/google: the Firebase ID token from "Continue with
 * Google", and what to do with it.
 */
class GoogleSignInRequest extends ApiRequest
{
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
            'id_token' => ['required', 'string', 'max:8192'],
            'intent' => ['nullable', 'string', 'in:confirm,link'],
            'redirect' => ['nullable', 'string', 'max:2048'],
            'remember' => ['nullable', 'boolean'],
        ];
    }

    /**
     * @return array<string, array<string, mixed>>
     */
    public function bodyParameters(): array
    {
        return [
            'id_token' => ['description' => 'The Firebase Authentication ID token from signing in with Google in the browser.', 'example' => 'eyJhbGciOiJSUzI1NiIs...'],
            'intent' => ['description' => 'Signed-in users only: "confirm" (prove it is them before a sensitive action) or "link" (add Google sign-in). Omit to sign in.', 'example' => null],
            'redirect' => ['description' => 'A path inside the frontend to return to afterwards.', 'example' => '/app/reports'],
            'remember' => ['description' => 'Keep me signed in (sign-in only).', 'example' => false],
        ];
    }
}
