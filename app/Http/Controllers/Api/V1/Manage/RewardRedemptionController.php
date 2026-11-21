<?php

namespace App\Http\Controllers\Api\V1\Manage;

use App\Enums\RewardRedemptionStatus;
use App\Http\Controllers\Api\V1\ApiController;
use App\Http\Resources\V1\RewardRedemptionResource;
use App\Models\Reward;
use App\Models\RewardRedemption;
use App\Models\User;
use App\Services\Jurisdiction;
use App\Services\RewardService;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/**
 * @group Reward Management
 *
 * Redemptions waiting to be collected, handing rewards over, and
 * cancelling redemptions with a refund.
 */
class RewardRedemptionController extends ApiController
{
    /**
     * Redemptions in the user's municipalities, waiting ones first.
     *
     * @queryParam status string pending, claimed, or cancelled. Example: pending
     * @queryParam reward_id integer Only this reward's redemptions.
     * @queryParam search string Matches the resident's name. Example: Santos
     * @queryParam per_page integer Rows per page, 1 to 100. Example: 25
     * @queryParam page integer The page number. Example: 1
     */
    public function index(Request $request, Jurisdiction $jurisdiction): AnonymousResourceCollection
    {
        $this->authorize('viewAny', Reward::class);
        $request->validate([
            'status' => ['nullable', Rule::enum(RewardRedemptionStatus::class)],
            'reward_id' => ['nullable', 'integer'],
            'search' => ['nullable', 'string', 'max:100'],
            'per_page' => ['nullable', 'integer', 'min:1', 'max:100'],
        ]);

        /** @var User $user */
        $user = $request->user();
        $municipalityIds = $jurisdiction->officeMunicipalityIds($user);

        $redemptions = RewardRedemption::query()
            ->with(['reward', 'user:id,name', 'claimedBy:id,name'])
            ->when($municipalityIds !== null, fn (Builder $scoped) => $scoped->whereIn('municipality_id', $municipalityIds ?? []))
            ->when($request->filled('status'), fn (Builder $status) => $status->where('status', $request->string('status')->toString()))
            ->when($request->filled('reward_id'), fn (Builder $reward) => $reward->where('reward_id', $request->integer('reward_id')))
            ->when($request->filled('search'), fn (Builder $named) => $named->whereHas('user', fn (Builder $resident) => $resident
                ->where('name', 'like', '%'.addcslashes($request->string('search')->toString(), '%_\\').'%')))
            ->orderByRaw('CASE WHEN status = ? THEN 0 ELSE 1 END', [RewardRedemptionStatus::Pending->value])
            ->latest()
            ->latest('id')
            ->paginate($request->integer('per_page', 25))
            ->withQueryString();

        return RewardRedemptionResource::collection($redemptions);
    }

    /**
     * Hand a reward over, by its claim code (scanned or typed) or picked
     * from the list. Repeating it reports already_claimed.
     */
    public function claim(Request $request, RewardService $rewards): JsonResponse
    {
        $this->authorize('viewAny', Reward::class);
        $request->validate([
            'code' => ['required_without:redemption_id', 'nullable', 'string', 'max:64'],
            'redemption_id' => ['required_without:code', 'nullable', 'integer'],
        ]);

        $redemption = $request->filled('code')
            ? RewardRedemption::query()->where('claim_code', RewardRedemption::normalizeClaimCode($request->string('code')->toString()))->first()
            : RewardRedemption::query()->find($request->integer('redemption_id'));

        // Codes from another municipality read as unknown, so they reveal nothing.
        if ($redemption === null || ! $this->isAble('claim', $redemption)) {
            throw ValidationException::withMessages(['code' => 'No redemption matches this code.']);
        }

        /** @var User $user */
        $user = $request->user();
        $result = $rewards->claim($redemption, $user);

        return response()->json(['data' => [
            'redemption' => (new RewardRedemptionResource($result['redemption']->load(['reward', 'user:id,name', 'claimedBy:id,name'])))->resolve($request),
            'already_claimed' => $result['already_claimed'],
        ]]);
    }

    /**
     * Cancel a redemption that has not been collected, for example when the
     * reward ran out. The resident is refunded and told the reason.
     */
    public function cancel(Request $request, RewardRedemption $redemption, RewardService $rewards): RewardRedemptionResource
    {
        $this->authorize('cancelRedemption', $redemption);
        $validated = $request->validate(['reason' => ['required', 'string', 'max:500']]);

        /** @var User $user */
        $user = $request->user();

        return new RewardRedemptionResource($rewards->cancel($redemption, $user, $validated['reason'])->load(['reward', 'user:id,name', 'claimedBy:id,name']));
    }
}
