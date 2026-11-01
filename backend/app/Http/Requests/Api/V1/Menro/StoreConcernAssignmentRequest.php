<?php

namespace App\Http\Requests\Api\V1\Menro;

use Illuminate\Contracts\Validation\ValidationRule;

/**
 * Validates POST /menro/concerns/{concern}/assignments.
 */
class StoreConcernAssignmentRequest extends ConcernActionRequest
{
    protected ?string $ability = 'manage';

    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'assigned_to_id' => ['required', 'integer', 'exists:users,id'],
            'target_date' => ['nullable', 'date', 'after_or_equal:today'],
            'note' => ['nullable', 'string', 'max:1000'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'assigned_to_id.exists' => 'Choose an active staff member of this MENRO office.',
        ];
    }
}
