<?php

namespace App\Http\Requests\Api\V1\Manage;

use App\Http\Requests\Api\V1\ApiRequest;
use Illuminate\Auth\Access\Response;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Support\Facades\Gate;

/**
 * Validates POST /manage/events/{event}/check-ins: a scanned or typed
 * ticket, or a registration picked from the attendance list.
 */
class StoreEcoEventCheckInRequest extends ApiRequest
{
    public function authorize(): Response
    {
        return Gate::inspect('checkIn', $this->route('event'));
    }

    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'ticket' => ['required_without:registration_id', 'nullable', 'string', 'max:64'],
            'registration_id' => ['required_without:ticket', 'nullable', 'integer'],
        ];
    }
}
