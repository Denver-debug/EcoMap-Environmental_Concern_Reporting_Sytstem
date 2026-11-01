<?php

namespace App\Http\Requests\Api\V1\Admin;

use App\Enums\PointEvent;
use App\Permissions\V1\Abilities;
use Illuminate\Auth\Access\Response;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;

/**
 * Validates PUT /admin/point-rules: sets one event's points for the
 * platform or a municipality. The scope is checked after validation,
 * because it depends on the validated municipality.
 */
class ReplacePointRuleRequest extends FormRequest
{
    public function authorize(): Response
    {
        return Gate::inspect(Abilities::ManageOffice);
    }

    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'municipality_id' => ['nullable', 'integer', 'exists:municipalities,id'],
            'event' => ['required', Rule::enum(PointEvent::class)],
            'points' => ['required', 'integer', 'min:0', 'max:500'],
            'is_active' => ['required', 'boolean'],
        ];
    }
}
