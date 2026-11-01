<?php

namespace App\Http\Requests\Api\V1\Admin;

use App\Enums\UserStatus;
use App\Http\Requests\Api\V1\ApiRequest;
use App\Models\User;
use Illuminate\Auth\Access\Response;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Password;

/**
 * Validates PUT /admin/users/{user}. The password is optional: an empty
 * value keeps the current one.
 */
class ReplaceUserRequest extends ApiRequest
{
    public function authorize(): Response
    {
        $account = $this->managedUser();

        return $account === null ? Response::denyAsNotFound() : Gate::inspect('manage', $account);
    }

    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'name' => ['required', 'string', 'max:120'],
            'email' => ['required', 'string', 'lowercase', 'email', 'max:255', Rule::unique(User::class)->ignore($this->managedUser()?->id)],
            'phone' => ['nullable', 'string', 'max:40'],
            'status' => ['required', Rule::enum(UserStatus::class)],
            'municipality_id' => ['nullable', 'integer', 'exists:municipalities,id'],
            'barangay_id' => ['nullable', 'integer', Rule::exists('barangays', 'id')->where('municipality_id', $this->integer('municipality_id'))],
            'password' => ['nullable', 'string', Password::defaults()],
        ];
    }

    /**
     * The account in the URL; null only when no route is bound (documentation tools).
     */
    public function managedUser(): ?User
    {
        $user = $this->route('user');

        return $user instanceof User ? $user : null;
    }
}
