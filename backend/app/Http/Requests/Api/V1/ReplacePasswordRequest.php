<?php

namespace App\Http\Requests\Api\V1;

use App\Models\User;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Password;
use Illuminate\Validation\Validator;

/**
 * Validates PUT /profile/password: the signed-in user's new password,
 * confirmed with the current one. Accounts created through Google sign-in
 * have no password yet and set their first one without it.
 */
class ReplacePasswordRequest extends ApiRequest
{
    /**
     * Any signed-in user may send it, for their own account.
     */
    public function authorize(): bool
    {
        return $this->user() !== null;
    }

    /**
     * Setting a first password (Google-only accounts) has no current one to
     * check, so it needs a recent sign-in or confirmation instead.
     */
    protected function requiresRecentConfirmation(): bool
    {
        return $this->currentPasswordHash() === null;
    }

    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'current_password' => [Rule::requiredIf(fn () => $this->currentPasswordHash() !== null), 'nullable', 'string'],
            'password' => ['required', 'confirmed', Password::defaults()],
        ];
    }

    /**
     * @return array<int, callable(Validator): void>
     */
    public function after(): array
    {
        return [
            function (Validator $validator) {
                $hash = $this->currentPasswordHash();

                // Checked only once everything else is valid, so it is reported on its own.
                if ($hash !== null && $validator->errors()->isEmpty() && ! Hash::check($this->string('current_password')->toString(), $hash)) {
                    $validator->errors()->add('current_password', 'The current password is incorrect.');
                }
            },
        ];
    }

    /**
     * Null-safe so documentation tools can read the rules while no one is signed in.
     */
    private function currentPasswordHash(): ?string
    {
        $user = $this->user();

        return $user instanceof User ? $user->password : null;
    }
}
