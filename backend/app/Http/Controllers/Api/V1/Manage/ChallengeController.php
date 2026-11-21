<?php

namespace App\Http\Controllers\Api\V1\Manage;

use App\Enums\ChallengeScope;
use App\Http\Controllers\Api\V1\ApiController;
use App\Http\Filters\V1\ChallengeFilter;
use App\Http\Requests\Api\V1\Manage\ReplaceChallengeRequest;
use App\Http\Requests\Api\V1\Manage\StoreChallengeRequest;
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

/**
 * @group Challenge Management
 *
 * Challenge administration for system administrators (all scopes) and
 * MENRO administrators (their municipality).
 */
class ChallengeController extends ApiController
{
    /**
     * @queryParam status string Challenge status. Example: active
     * @queryParam scope string platform, municipality, or barangay.
     * @queryParam type string Challenge type.
     * @queryParam municipality_id integer Municipality id.
     * @queryParam search string Matches the title.
     * @queryParam sort string title, startsAt, endsAt, createdAt, or updatedAt; prefix with - for descending. Example: -updatedAt
     * @queryParam per_page integer Rows per page, 1 to 100.
     * @queryParam page integer The page number. Example: 1
     */
    public function index(Request $request, Jurisdiction $jurisdiction, ChallengeLifecycleService $lifecycle, ChallengeFilter $filters): AnonymousResourceCollection
    {
        $this->authorize('viewAny', Challenge::class);
        $request->validate($filters->rules());
        $lifecycle->syncDue();

        /** @var User $user */
        $user = $request->user();
        $managed = $jurisdiction->managedMunicipalityIds($user);

        $query = $this->withStats(Challenge::query())
            ->with(['municipality:id,name,timezone', 'rewardBadge'])
            ->when($managed !== null, fn (Builder $scoped) => $scoped->where(fn (Builder $visible) => $visible
                ->where('scope', ChallengeScope::Platform)
                ->orWhereIn('municipality_id', $managed ?? [])))
            ->filter($filters);

        return ChallengeResource::collection($query->paginate($request->integer('per_page', 15))->withQueryString());
    }

    public function store(StoreChallengeRequest $request, ChallengeService $challenges): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();

        $challenge = $challenges->create($request->challengeAttributes(), $request->barangayIds(), $request->categoryIds(), $user);

        return (new ChallengeResource($this->present($challenge)))->response()->setStatusCode(201);
    }

    public function show(Challenge $challenge, ChallengeLifecycleService $lifecycle): ChallengeResource
    {
        $this->authorize('view', $challenge);
        $lifecycle->syncDue();

        return new ChallengeResource($this->present($challenge->refresh()));
    }

    public function replace(ReplaceChallengeRequest $request, Challenge $challenge, ChallengeService $challenges): ChallengeResource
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
            ->with(['municipality:id,name,timezone', 'barangays:id,name', 'categories:id,name', 'rewardBadge', 'createdBy:id,name', 'updatedBy:id,name', ...ChallengeResource::WINNER_RELATIONS])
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
