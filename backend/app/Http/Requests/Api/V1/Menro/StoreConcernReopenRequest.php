<?php

namespace App\Http\Requests\Api\V1\Menro;

use Illuminate\Contracts\Validation\ValidationRule;

/**
 * Validates POST /menro/concerns/{concern}/reopen.
 */
class StoreConcernReopenRequest extends ConcernActionRequest
{
    protected ?string $ability = 'manage';

    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'reason' => ['required', 'string', 'min:5', 'max:1000'],
        ];
    }
}
