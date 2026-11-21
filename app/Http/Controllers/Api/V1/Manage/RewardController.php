<?php

namespace App\Http\Controllers\Api\V1\Manage;

use App\Enums\RewardRedemptionStatus;
use App\Http\Controllers\Api\V1\ApiController;
use App\Http\Requests\Api\V1\Manage\ReplaceRewardRequest;
use App\Http\Requests\Api\V1\Manage\StoreRewardRequest;
use App\Http\Resources\V1\RewardResource;
use App\Models\Reward;
use App\Models\User;
use App\Services\Jurisdiction;
use App\Services\RewardService;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Validation\Rule;

/**
 * @group Reward Management
 *
 * The rewards catalog. MENRO administrators manage their municipality's
 * rewards and system administrators manage all of them; MENRO staff can
 * open the catalog to hand rewards over.
 */
class RewardController extends ApiController
{
    /**
     * @queryParam status string active or inactive. Example: active
     * @queryParam municipality_id integer Municipality id.
     * @queryParam search string Matches the title.
     * @queryParam per_page integer Rows per page, 1 to 100.
     * @queryParam page integer The page number. Example: 1
     */
    public function index(Request $request, Jurisdiction $jurisdiction): AnonymousResourceCollection
    {
        $this->authorize('viewAny', Reward::class);
        $request->validate([
            'status' => ['nullable', Rule::in(['active', 'inactive'])],
            'municipality_id' => ['nullable', 'integer'],
            'search' => ['nullable', 'string', 'max:100'],
            'per_page' => ['nullable', 'integer', 'min:1', 'max:100'],
        ]);

        /** @var User $user */
        $user = $request->user();
        $municipalityIds = $jurisdiction->officeMunicipalityIds($user);

        $query = $this->withStats(Reward::query())
            ->with(['municipality:id,name,timezone'])
            ->when($municipalityIds !== null, fn (Builder $scoped) => $scoped->whereIn('municipality_id', $municipalityIds ?? []))
            ->when($request->filled('municipality_id'), fn (Builder $scoped) => $scoped->where('municipality_id', $request->integer('municipality_id')))
            ->when($request->filled('status'), fn (Builder $status) => $status->where('is_active', $request->string('status')->toString() === 'active'))
            ->when($request->filled('search'), fn (Builder $named) => $named->where('title', 'like', '%'.addcslashes($request->string('search')->toString(), '%_\\').'%'))
            ->orderByDesc('is_active')
            ->orderBy('min_level')
            ->orderBy('cost')
            ->orderBy('id');

        return RewardResource::collection($query->paginate($request->integer('per_page', 15))->withQueryString());
    }

    public function store(StoreRewardRequest $request, RewardService $rewards): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();

        $reward = $rewards->create($request->rewardAttributes(), $user);

        return (new RewardResource($this->present($reward)))->response()->setStatusCode(201);
    }

    public function show(Reward $reward): RewardResource
    {
        $this->authorize('view', $reward);

        return new RewardResource($this->present($reward));
    }

    public function replace(ReplaceRewardRequest $request, Reward $reward, RewardService $rewards): RewardResource
    {
        /** @var User $user */
        $user = $request->user();

        return new RewardResource($this->present($rewards->update($reward, $request->rewardAttributes(), $user)));
    }

    private function present(Reward $reward): Reward
    {
        return $this->withStats(Reward::query())
            ->with(['municipality:id,name,timezone', 'createdBy:id,name', 'updatedBy:id,name'])
            ->findOrFail($reward->id);
    }

    /**
     * @param  Builder<Reward>  $query
     * @return Builder<Reward>
     */
    private function withStats(Builder $query): Builder
    {
        return $query->withCount([
            'heldRedemptions as held_count',
            'redemptions as pending_count' => fn (Builder $pending) => $pending->where('status', RewardRedemptionStatus::Pending),
            'redemptions as claimed_count' => fn (Builder $claimed) => $claimed->where('status', RewardRedemptionStatus::Claimed),
        ]);
    }
}
