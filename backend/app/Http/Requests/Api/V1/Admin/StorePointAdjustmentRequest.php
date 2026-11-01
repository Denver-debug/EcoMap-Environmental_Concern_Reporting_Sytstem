<?php

namespace App\Http\Requests\Api\V1\Admin;

use App\Permissions\V1\Abilities;
use Illuminate\Auth\Access\Response;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Gate;

/**
 * Validates POST /admin/point-adjustments: a signed correction with a reason.
 * Whether the target resident is within the actor's municipality is checked
 * after validation, because it needs the validated user.
 */
class StorePointAdjustmentRequest extends FormRequest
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
            'user_id' => ['required', 'integer', 'exists:users,id'],
            'points' => ['required', 'integer', 'between:-1000,1000', 'not_in:0'],
            'reason' => ['required', 'string', 'min:5', 'max:250'],
        ];
    }
}
