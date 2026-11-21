<?php

namespace App\Http\Requests\Api\V1\Manage;

use App\Http\Requests\Api\V1\ApiRequest;
use Illuminate\Auth\Access\Response;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Support\Facades\Gate;

/**
 * Validates POST /manage/challenges/{challenge}/winners: the winning
 * entries of a photo contest, first place first.
 */
class StoreChallengeWinnersRequest extends ApiRequest
{
    public function authorize(): Response
    {
        return Gate::inspect('update', $this->route('challenge'));
    }

    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'winners' => ['required', 'array', 'min:1', 'max:'.(int) config('ecomap.gallery.max_contest_winners', 10)],
            'winners.*' => ['required', 'integer', 'distinct'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'winners.required' => 'Choose at least one winning entry.',
            'winners.*.distinct' => 'Each entry can win only one place.',
        ];
    }

    /**
     * @return list<int>
     */
    public function postIds(): array
    {
        return array_values(array_map('intval', (array) $this->input('winners', [])));
    }
}
