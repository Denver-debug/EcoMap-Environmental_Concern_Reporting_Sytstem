<?php

namespace App\Http\Requests\Api\V1\Manage;

use App\Http\Requests\Api\V1\ApiRequest;
use App\Services\EcoEventService;
use Illuminate\Auth\Access\Response;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;

/**
 * Validates POST /manage/events/{event}/transitions (publish, cancel).
 */
class StoreEcoEventTransitionRequest extends ApiRequest
{
    public function authorize(): Response
    {
        return Gate::inspect('update', $this->route('event'));
    }

    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'action' => ['required', Rule::in(EcoEventService::ACTIONS)],
            // Sent to registrants; required when cancelling a published event.
            'reason' => ['nullable', 'string', 'max:500'],
        ];
    }
}
