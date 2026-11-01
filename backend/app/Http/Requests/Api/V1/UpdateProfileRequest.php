<?php

namespace App\Http\Requests\Api\V1;

use App\Models\User;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Validation\Rule;

class UpdateProfileRequest extends ApiRequest
{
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
            'email' => ['required', 'string', 'lowercase', 'email', 'max:255', Rule::unique(User::class)->ignore($user instanceof User ? $user->id : null)],
            'phone' => ['nullable', 'string', 'max:40', 'regex:/^[0-9+\-\s()]{7,40}$/'],
            'municipality_id' => ['nullable', 'integer', Rule::exists('municipalities', 'id')->where('is_active', true)],
            'barangay_id' => [
                'nullable',
                'integer',
                Rule::exists('barangays', 'id')
                    ->where('municipality_id', $this->integer('municipality_id'))
                    ->where('is_active', true),
            ],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'barangay_id.exists' => 'Choose a barangay within the selected municipality.',
            'phone.regex' => 'Enter a valid contact number.',
        ];
    }
}
