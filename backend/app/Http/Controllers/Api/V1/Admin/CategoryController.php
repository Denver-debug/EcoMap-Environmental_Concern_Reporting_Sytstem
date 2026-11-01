<?php

namespace App\Http\Controllers\Api\V1\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\Api\V1\Admin\StoreCategoryRequest;
use App\Http\Resources\V1\ConcernCategoryResource;
use App\Models\ConcernCategory;
use App\Models\User;
use App\Services\ActivityLogger;
use App\Support\ColorContrast;
use Closure;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

/**
 * Platform-wide concern categories. Categories in use are deactivated,
 * not deleted.
 */
class CategoryController extends Controller
{
    public function index(): AnonymousResourceCollection
    {
        Gate::authorize('manage-platform');

        return ConcernCategoryResource::collection(ConcernCategory::query()->withCount('concerns')->ordered()->get());
    }

    public function store(StoreCategoryRequest $request, ActivityLogger $activity): JsonResponse
    {
        $validated = $request->validated();

        $category = ConcernCategory::query()->create([...$validated, 'slug' => $this->slugFor($validated['name'])]);

        /** @var User $actor */
        $actor = $request->user();
        $activity->log('category.created', $category, ['name' => $category->name], $actor);

        return (new ConcernCategoryResource($category))->response()->setStatusCode(201);
    }

    public function update(Request $request, ConcernCategory $category, ActivityLogger $activity): ConcernCategoryResource
    {
        Gate::authorize('manage-platform');
        $validated = $request->validate($this->rules($category));

        $category->fill($validated);
        $changed = array_keys($category->getDirty());
        $category->save();

        /** @var User $actor */
        $actor = $request->user();
        $activity->log('category.updated', $category, ['fields' => $changed], $actor);

        return new ConcernCategoryResource($category->loadCount('concerns'));
    }

    /**
     * @return array<string, mixed>
     */
    private function rules(?ConcernCategory $category = null): array
    {
        return [
            'name' => ['required', 'string', 'max:80', Rule::unique('concern_categories', 'name')->ignore($category?->id)],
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

    private function slugFor(string $name): string
    {
        $base = Str::slug($name) ?: 'category';
        $slug = $base;
        $suffix = 2;

        while (ConcernCategory::query()->where('slug', $slug)->exists()) {
            $slug = $base.'-'.$suffix++;
        }

        return $slug;
    }
}
