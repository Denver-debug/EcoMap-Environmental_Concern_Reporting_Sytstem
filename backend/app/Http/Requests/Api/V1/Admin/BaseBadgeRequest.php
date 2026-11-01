<?php

namespace App\Http\Requests\Api\V1\Admin;

use App\Enums\BadgeCriteria;
use App\Models\Badge;
use App\Permissions\V1\Abilities;
use Illuminate\Auth\Access\Response;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;

/**
 * Shared by creating and replacing a platform badge.
 */
class BaseBadgeRequest extends FormRequest
{
    public function authorize(): Response
    {
        return Gate::inspect(Abilities::ManagePlatform);
    }

    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        $badge = $this->route('badge');

        return [
            'name' => ['required', 'string', 'max:80', Rule::unique('badges', 'name')->ignore($badge instanceof Badge ? $badge->id : null)],
            'description' => ['required', 'string', 'max:255'],
            'icon' => ['nullable', 'string', 'max:40', 'regex:/^[a-z0-9-]+$/'],
            'criteria_type' => ['required', Rule::enum(BadgeCriteria::class)],
            'threshold' => ['required', 'integer', 'min:1', 'max:100000'],
            'is_active' => ['required', 'boolean'],
        ];
    }
}
