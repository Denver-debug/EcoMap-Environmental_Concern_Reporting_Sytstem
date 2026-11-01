<?php

namespace App\Http\Controllers\Api\V1\Admin;

use App\Enums\BadgeCriteria;
use App\Http\Controllers\Controller;
use App\Http\Requests\Api\V1\Admin\StoreBadgeRequest;
use App\Http\Resources\V1\BadgeResource;
use App\Models\Badge;
use App\Models\User;
use App\Services\ActivityLogger;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

/**
 * Platform badges. Changing criteria never revokes badges already earned.
 */
class BadgeController extends Controller
{
    public function index(): AnonymousResourceCollection
    {
        Gate::authorize('manage-office');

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

    public function update(Request $request, Badge $badge, ActivityLogger $activity): BadgeResource
    {
        Gate::authorize('manage-platform');
        $validated = $request->validate($this->rules($badge));

        $badge->fill($validated);
        $changed = array_keys($badge->getDirty());
        $badge->save();

        /** @var User $actor */
        $actor = $request->user();
        $activity->log('badge.updated', $badge, ['fields' => $changed], $actor);

        return new BadgeResource($badge->loadCount('users'));
    }

    /**
     * @return array<string, mixed>
     */
    private function rules(?Badge $badge = null): array
    {
        return [
            'name' => ['required', 'string', 'max:80', Rule::unique('badges', 'name')->ignore($badge?->id)],
            'description' => ['required', 'string', 'max:255'],
            'icon' => ['nullable', 'string', 'max:40', 'regex:/^[a-z0-9-]+$/'],
            'criteria_type' => ['required', Rule::enum(BadgeCriteria::class)],
            'threshold' => ['required', 'integer', 'min:1', 'max:100000'],
            'is_active' => ['required', 'boolean'],
        ];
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
