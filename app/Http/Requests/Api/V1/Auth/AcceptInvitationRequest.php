<?php

namespace App\Http\Requests\Api\V1\Auth;

use App\Http\Requests\Api\V1\ApiRequest;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Validation\Rules\Password;

/**
 * Validates POST /auth/invitation/{id}/{hash}: the password the invited
 * person chooses. The signed link is the proof of the invitation.
 */
class AcceptInvitationRequest extends ApiRequest
{
    /**
     * Public endpoint: the signed link proves the invitation.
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
            'password' => ['required', 'confirmed', Password::defaults()],
        ];
    }
}
