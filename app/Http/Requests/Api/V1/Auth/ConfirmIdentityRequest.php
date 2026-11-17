<?php

namespace App\Http\Requests\Api\V1\Auth;

use App\Http\Requests\Api\V1\ApiRequest;
use App\Models\User;
use App\Services\TwoFactor;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\Validator;

/**
 * Validates POST /auth/confirmation: the signed-in user's password, or a
 * code from their authenticator app when two-factor is on. Accounts that
 * sign in only with Google (and have no authenticator) confirm through
 * Google instead.
 */
class ConfirmIdentityRequest extends ApiRequest
{
    /**
     * Any signed-in user may send it, for their own session.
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
            'password' => ['required_without:code', 'nullable', 'string'],
            'code' => ['required_without:password', 'nullable', 'string', 'max:10'],
        ];
    }

    /**
     * @return array<int, callable(Validator): void>
     */
    public function after(): array
    {
        return [
            function (Validator $validator) {
                $user = $this->user();

                if ($validator->errors()->isNotEmpty() || ! $user instanceof User) {
                    return;
                }

                if ($this->filled('code')) {
                    if (! $user->hasTwoFactorEnabled()) {
                        $validator->errors()->add('code', 'Two-factor authentication is not on for this account. Use your password.');
                    } elseif (! app(TwoFactor::class)->verify($user, $this->string('code')->toString())) {
                        $validator->errors()->add('code', 'That code is not right. Enter the newest code from your authenticator app.');
                    }

                    return;
                }

                if ($user->password === null) {
                    $validator->errors()->add('password', 'This account signs in with Google. Confirm with Google instead.');
                } elseif (! Hash::check($this->string('password')->toString(), $user->password)) {
                    $validator->errors()->add('password', 'The password is incorrect.');
                }
            },
        ];
    }

    /**
     * @return array<string, array<string, string>>
     */
    public function bodyParameters(): array
    {
        return [
            'password' => ['description' => 'The current password of the signed-in account.', 'example' => 'Valid!Passw0rd-2026'],
            'code' => ['description' => 'Instead of the password: a code from the authenticator app (two-factor accounts).', 'example' => '123456'],
        ];
    }
}
