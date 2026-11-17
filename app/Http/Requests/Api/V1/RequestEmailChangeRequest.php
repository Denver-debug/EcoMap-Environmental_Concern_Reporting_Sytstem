<?php

namespace App\Http\Requests\Api\V1;

use App\Models\User;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Validation\Rule;

/**
 * Validates POST /profile/email: the address the signed-in user wants to
 * move their account to. Needs a recent sign-in or confirmation, so a
 * borrowed or stolen session cannot point the account elsewhere.
 */
class RequestEmailChangeRequest extends ApiRequest
{
    /**
     * Any signed-in user may send it, for their own account.
     */
    public function authorize(): bool
    {
        return $this->user() !== null;
    }

    protected function requiresRecentConfirmation(): bool
    {
        return true;
    }

    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        // Null-safe so documentation tools can read the rules while no one is signed in.
        $user = $this->user();
        $current = $user instanceof User ? $user->email : null;

        return [
            'email' => [
                'required', 'string', 'lowercase', 'email', 'max:255',
                Rule::notIn(array_filter([$current])),
                Rule::unique(User::class),
            ],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'email.not_in' => 'This is already your email address.',
        ];
    }

    /**
     * @return array<string, array<string, string>>
     */
    public function bodyParameters(): array
    {
        return [
            'email' => ['description' => 'The new address. A confirmation link is sent to it; the account keeps its current address until the link is opened.', 'example' => 'ana.reyes@example.com'],
        ];
    }
}
