<?php

namespace App\Http\Requests\Api\V1\Admin;

use App\Models\ConcernCategory;
use App\Permissions\V1\Abilities;
use App\Support\ColorContrast;
use Closure;
use Illuminate\Auth\Access\Response;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;

/**
 * Shared by creating and replacing a platform-wide concern category.
 */
class BaseCategoryRequest extends FormRequest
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
        $category = $this->route('category');

        return [
            'name' => ['required', 'string', 'max:80', Rule::unique('concern_categories', 'name')->ignore($category instanceof ConcernCategory ? $category->id : null)],
            'description' => ['nullable', 'string', 'max:255'],
            'icon' => ['nullable', 'string', 'max:40', 'regex:/^[a-z0-9-]+$/'],
            // Map markers draw a white status glyph on this colour, so it must stay legible.
            'color' => ['nullable', 'string', 'regex:/^#[0-9a-fA-F]{6}$/', function (string $attribute, mixed $value, Closure $fail) {
                if (is_string($value) && preg_match('/^#[0-9a-fA-F]{6}$/', $value) && ColorContrast::ratio($value, '#ffffff') < ColorContrast::GRAPHIC_MINIMUM) {
                    $fail('Choose a darker colour so white map symbols stay readable on it.');
                }
            }],
            'sort_order' => ['required', 'integer', 'min:0', 'max:1000'],
            'is_active' => ['required', 'boolean'],
        ];
    }
}
