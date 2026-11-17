<?php

namespace App\Http\Requests\Api\V1\Menro;

use App\Enums\ConcernStatus;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Validation\Rule;

/**
 * Validates POST /menro/concerns/{concern}/transitions. The policy ability
 * depends on the requested status, so the controller checks it afterwards.
 */
class StoreConcernTransitionRequest extends ConcernActionRequest
{
    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'status' => ['required', Rule::in([
                ConcernStatus::UnderVerification->value,
                ConcernStatus::Verified->value,
                ConcernStatus::Rejected->value,
                ConcernStatus::Duplicate->value,
                ConcernStatus::InProgress->value,
            ])],
            'note' => ['nullable', 'string', 'max:1000', Rule::requiredIf($this->input('status') === ConcernStatus::Rejected->value)],
            'internal_note' => ['nullable', 'string', 'max:2000'],
            'duplicate_of_id' => ['nullable', 'integer', Rule::requiredIf($this->input('status') === ConcernStatus::Duplicate->value)],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'note.required' => 'Give the reporter a reason for rejecting the report.',
            'duplicate_of_id.required' => 'Choose the original report this one duplicates.',
        ];
    }

    public function status(): ConcernStatus
    {
        return ConcernStatus::from($this->validated('status'));
    }
}
