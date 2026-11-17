<?php

namespace App\Http\Requests\Api\V1\Menro;

use App\Enums\ConcernPriority;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Validation\Rule;

/**
 * Validates PATCH /menro/concerns/{concern}: the MENRO-assigned priority.
 */
class UpdateConcernPriorityRequest extends ConcernActionRequest
{
    protected ?string $ability = 'manage';

    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'priority' => ['required', Rule::enum(ConcernPriority::class)],
        ];
    }

    public function priority(): ConcernPriority
    {
        return ConcernPriority::from($this->validated('priority'));
    }
}
