<?php

namespace App\Http\Requests\Api\V1\Manage;

use App\Http\Requests\Api\V1\ApiRequest;
use App\Services\Challenges\ChallengeLifecycleService;
use Illuminate\Auth\Access\Response;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;

/**
 * Validates POST /manage/challenges/{challenge}/transitions (publish, pause,
 * resume, complete, archive).
 */
class StoreChallengeTransitionRequest extends ApiRequest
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
