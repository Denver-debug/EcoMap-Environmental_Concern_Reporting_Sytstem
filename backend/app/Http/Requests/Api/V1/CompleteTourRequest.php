<?php

namespace App\Http\Requests\Api\V1;

use App\Enums\Tour;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Validation\Rule;

/**
 * Validates POST /profile/tours: the area whose walkthrough was finished or skipped.
 */
class CompleteTourRequest extends ApiRequest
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
        return [
            'tour' => ['required', Rule::enum(Tour::class)],
        ];
    }
}
