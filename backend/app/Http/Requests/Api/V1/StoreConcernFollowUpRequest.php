<?php

namespace App\Http\Requests\Api\V1;

use App\Models\EnvironmentalConcern;
use Illuminate\Contracts\Validation\ValidationRule;

/**
 * Validates POST /reports/{concern}/follow-up. Only the report's own
 * reporter may send it; anyone else gets 404, as for the report itself.
 */
class StoreConcernFollowUpRequest extends ApiRequest
{
    public function authorize(): bool
    {
        $concern = $this->route('concern');

        abort_unless($concern instanceof EnvironmentalConcern && $concern->reporter_id === $this->user()?->id, 404);

        return true;
    }

    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'note' => ['required', 'string', 'min:10', 'max:1000'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'note.required' => 'Tell MENRO what you still see.',
            'note.min' => 'Describe what you still see in at least :min characters.',
        ];
    }
}
