<?php

namespace App\Http\Requests\Api\V1\Manage;

use App\Services\Challenges\ChallengeLifecycleService;
use Illuminate\Auth\Access\Response;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;

/**
 * Validates POST /manage/challenges/{challenge}/transitions (publish, pause,
 * resume, complete, archive).
 */
class StoreChallengeTransitionRequest extends FormRequest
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
            'action' => ['required', Rule::in(ChallengeLifecycleService::ACTIONS)],
        ];
    }
}
