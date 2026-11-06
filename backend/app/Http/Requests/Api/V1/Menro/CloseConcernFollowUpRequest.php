<?php

namespace App\Http\Requests\Api\V1\Menro;

use Illuminate\Contracts\Validation\ValidationRule;

/**
 * Validates POST /menro/concerns/{concern}/follow-up/close.
 */
class CloseConcernFollowUpRequest extends ConcernActionRequest
{
    protected ?string $ability = 'manage';

    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'reply' => ['required', 'string', 'min:5', 'max:1000'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'reply.required' => 'Tell the reporter why the report stays resolved.',
        ];
    }
}
