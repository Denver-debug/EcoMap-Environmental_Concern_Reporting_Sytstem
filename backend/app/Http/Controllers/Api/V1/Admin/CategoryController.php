<?php

namespace App\Http\Controllers\Api\V1\Admin;

use App\Http\Controllers\Api\V1\ApiController;
use App\Http\Requests\Api\V1\Admin\ReplaceCategoryRequest;
use App\Http\Requests\Api\V1\Admin\StoreCategoryRequest;
use App\Http\Resources\V1\ConcernCategoryResource;
use App\Models\ConcernCategory;
use App\Models\User;
use App\Permissions\V1\Abilities;
use App\Services\ActivityLogger;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Support\Str;

/**
 * @group Administration
 *
 * Platform-wide concern categories. Categories in use are deactivated,
 * not deleted.
 */
class CategoryController extends ApiController
{
    public function index(): AnonymousResourceCollection
    {
        $this->authorize(Abilities::ManagePlatform);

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

    public function replace(ReplaceCategoryRequest $request, ConcernCategory $category, ActivityLogger $activity): ConcernCategoryResource
    {
        $validated = $request->validated();

        $category->fill($validated);
        $changed = array_keys($category->getDirty());
        $category->save();

        /** @var User $actor */
        $actor = $request->user();
        $activity->log('category.updated', $category, ['fields' => $changed], $actor);

        return new ConcernCategoryResource($category->loadCount('concerns'));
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
