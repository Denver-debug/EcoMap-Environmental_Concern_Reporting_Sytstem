<?php

namespace App\Http\Controllers\Api\V1\Admin;

use App\Http\Controllers\Api\V1\ApiController;
use App\Http\Requests\Api\V1\Admin\ReplaceBadgeRequest;
use App\Http\Requests\Api\V1\Admin\StoreBadgeRequest;
use App\Http\Resources\V1\BadgeResource;
use App\Models\Badge;
use App\Models\User;
use App\Permissions\V1\Abilities;
use App\Services\ActivityLogger;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Support\Str;

/**
 * @group Administration
 *
 * Platform badges. Changing criteria never revokes badges already earned.
 */
class BadgeController extends ApiController
{
    public function index(): AnonymousResourceCollection
    {
        $this->authorize(Abilities::ManageOffice);

        return BadgeResource::collection(Badge::query()->withCount('users')->orderBy('threshold')->orderBy('name')->get());
    }

    public function store(StoreBadgeRequest $request, ActivityLogger $activity): JsonResponse
    {
        $validated = $request->validated();

        $badge = Badge::query()->create([...$validated, 'slug' => $this->slugFor($validated['name'])]);

        /** @var User $actor */
        $actor = $request->user();
        $activity->log('badge.created', $badge, ['name' => $badge->name], $actor);

        return (new BadgeResource($badge))->response()->setStatusCode(201);
    }

    public function replace(ReplaceBadgeRequest $request, Badge $badge, ActivityLogger $activity): BadgeResource
    {
        $validated = $request->validated();

        $badge->fill($validated);
        $changed = array_keys($badge->getDirty());
        $badge->save();

        /** @var User $actor */
        $actor = $request->user();
        $activity->log('badge.updated', $badge, ['fields' => $changed], $actor);

        return new BadgeResource($badge->loadCount('users'));
    }

    private function slugFor(string $name): string
    {
        $base = Str::slug($name) ?: 'badge';
        $slug = $base;
        $suffix = 2;

        while (Badge::query()->where('slug', $slug)->exists()) {
            $slug = $base.'-'.$suffix++;
        }

        return $slug;
    }
}
