<?php

namespace App\Http\Controllers\Api\V1\Manage;

use App\Enums\ChallengeScope;
use App\Enums\ChallengeStatus;
use App\Enums\ChallengeType;
use App\Http\Controllers\Controller;
use App\Http\Requests\Api\V1\ChallengeRequest;
use App\Http\Resources\V1\ChallengeResource;
use App\Models\Challenge;
use App\Models\User;
use App\Services\Challenges\ChallengeLifecycleService;
use App\Services\Challenges\ChallengeService;
use App\Services\Jurisdiction;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;

/**
 * Challenge administration for system administrators (all scopes) and
 * MENRO administrators (their municipality).
 */
class ChallengeController extends Controller
{
    public function index(Request $request, Jurisdiction $jurisdiction, ChallengeLifecycleService $lifecycle): AnonymousResourceCollection
    {
        Gate::authorize('viewAny', Challenge::class);
        $request->validate([
            'status' => ['nullable', Rule::enum(ChallengeStatus::class)],
            'scope' => ['nullable', Rule::enum(ChallengeScope::class)],
            'type' => ['nullable', Rule::enum(ChallengeType::class)],
            'municipality_id' => ['nullable', 'integer'],
            'search' => ['nullable', 'string', 'max:100'],
            'per_page' => ['nullable', 'integer', 'min:1', 'max:100'],
        ]);
        $lifecycle->syncDue();

        /** @var User $user */
        $user = $request->user();
        $managed = $jurisdiction->managedMunicipalityIds($user);

        $query = $this->withStats(Challenge::query())
            ->with(['municipality:id,name,timezone', 'rewardBadge'])
            ->when($managed !== null, fn (Builder $scoped) => $scoped->where(fn (Builder $visible) => $visible
                ->where('scope', ChallengeScope::Platform)
                ->orWhereIn('municipality_id', $managed ?? [])))
            ->when($request->filled('status'), fn (Builder $q) => $q->where('status', $request->string('status')->toString()))
            ->when($request->filled('scope'), fn (Builder $q) => $q->where('scope', $request->string('scope')->toString()))
            ->when($request->filled('type'), fn (Builder $q) => $q->where('type', $request->string('type')->toString()))
            ->when($request->filled('municipality_id'), fn (Builder $q) => $q->where('municipality_id', $request->integer('municipality_id')))
            ->when($request->filled('search'), fn (Builder $q) => $q->where('title', 'like', '%'.addcslashes($request->string('search')->toString(), '%_\\').'%'))
            ->latest('updated_at');

        return ChallengeResource::collection($query->paginate($request->integer('per_page', 15))->withQueryString());
    }

    public function store(ChallengeRequest $request, ChallengeService $challenges): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();

        $challenge = $challenges->create($request->challengeAttributes(), $request->barangayIds(), $request->categoryIds(), $user);

        return (new ChallengeResource($this->present($challenge)))->response()->setStatusCode(201);
    }

    public function show(Challenge $challenge, ChallengeLifecycleService $lifecycle): ChallengeResource
    {
        Gate::authorize('view', $challenge);
        $lifecycle->syncDue();

        return new ChallengeResource($this->present($challenge->refresh()));
    }

    public function update(ChallengeRequest $request, Challenge $challenge, ChallengeService $challenges): ChallengeResource
    {
        /** @var User $user */
        $user = $request->user();

        $challenge = $challenges->update(
            $challenge,
            $request->challengeAttributes(),
            $request->has('barangay_ids') ? $request->barangayIds() : null,
            $request->has('category_ids') ? $request->categoryIds() : null,
            $user,
        );

        return new ChallengeResource($this->present($challenge));
    }

    private function present(Challenge $challenge): Challenge
    {
        return $this->withStats(Challenge::query())
            ->with(['municipality:id,name,timezone', 'barangays:id,name', 'categories:id,name', 'rewardBadge', 'createdBy:id,name', 'updatedBy:id,name'])
            ->findOrFail($challenge->id);
    }

    /**
     * @param  Builder<Challenge>  $query
     * @return Builder<Challenge>
     */
    private function withStats(Builder $query): Builder
    {
        return $query->withCount([
            'participations',
            'participations as completed_count' => fn (Builder $completed) => $completed->whereNotNull('completed_at'),
            'participations as rewarded_count' => fn (Builder $rewarded) => $rewarded->whereNotNull('rewarded_at'),
        ]);
    }
}
