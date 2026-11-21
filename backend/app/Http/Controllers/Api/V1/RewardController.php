<?php

namespace App\Http\Controllers\Api\V1;

use App\Enums\RewardRedemptionStatus;
use App\Http\Resources\V1\RewardRedemptionResource;
use App\Http\Resources\V1\RewardResource;
use App\Models\EcoPointTransaction;
use App\Models\Reward;
use App\Models\RewardRedemption;
use App\Models\User;
use App\Services\PointLedger;
use App\Services\RewardService;
use App\Support\EcoLevel;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Validation\Rule;

/**
 * @group Rewards
 *
 * Residents spend EcoPoints on non-monetary rewards from their MENRO
 * office's catalog, then collect them with a claim code.
 */
class RewardController extends ApiController
{
    /**
     * The municipality's available rewards, by level and then cost. Each
     * says whether the resident can redeem it now and, if not, why
     * (`refusal`). `meta` has the resident's balance and level.
     */
    public function index(Request $request, PointLedger $ledger, RewardService $rewards): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();

        $catalog = $user->municipality_id === null ? collect() : Reward::query()
            ->available()
            ->where('municipality_id', $user->municipality_id)
            ->withCount([
                'heldRedemptions as held_count',
                'heldRedemptions as my_count' => fn (Builder $mine) => $mine->whereBelongsTo($user),
            ])
            ->orderBy('min_level')
            ->orderBy('cost')
            ->orderBy('id')
            ->get();

        $balance = $ledger->balance($user);
        $level = EcoLevel::for((int) EcoPointTransaction::query()->whereBelongsTo($user)->earned()->sum('points'));

        return response()->json([
            'data' => $catalog->map(function (Reward $reward) use ($request, $rewards, $user, $balance, $level) {
                $mine = (int) $reward->getAttribute('my_count');
                $refusal = $rewards->refusal($reward, $user, $balance, $level['level'], (int) $reward->getAttribute('held_count'), $mine);

                return [
                    ...(new RewardResource($reward))->resolve($request),
                    'my_redemptions_count' => $mine,
                    'locked' => $level['level'] < $reward->min_level,
                    'can_redeem' => $refusal === null,
                    'refusal' => $refusal,
                ];
            })->values(),
            'meta' => ['balance' => $balance, 'level' => $level],
        ]);
    }

    /**
     * Redeem a reward. Spends its cost right away and returns the
     * redemption with the claim code to show MENRO.
     */
    public function redeem(Request $request, Reward $reward, RewardService $rewards): JsonResponse
    {
        abort_unless($this->isAble('browse', $reward), 404);

        /** @var User $user */
        $user = $request->user();

        $redemption = $rewards->redeem($reward, $user);

        return (new RewardRedemptionResource($redemption->load('reward')))->response()->setStatusCode(201);
    }

    /**
     * The resident's redemptions, ready-to-claim ones first, then newest.
     *
     * @queryParam status string pending, claimed, or cancelled. Example: pending
     * @queryParam per_page integer Rows per page, 1 to 50. Example: 10
     */
    public function redemptions(Request $request): AnonymousResourceCollection
    {
        $request->validate([
            'status' => ['nullable', Rule::enum(RewardRedemptionStatus::class)],
            'per_page' => ['nullable', 'integer', 'min:1', 'max:50'],
        ]);

        /** @var User $user */
        $user = $request->user();

        return RewardRedemptionResource::collection(
            $user->rewardRedemptions()
                ->with('reward')
                ->when($request->filled('status'), fn (Builder $status) => $status->where('status', $request->string('status')->toString()))
                ->orderByRaw('CASE WHEN status = ? THEN 0 ELSE 1 END', [RewardRedemptionStatus::Pending->value])
                ->latest()
                ->latest('id')
                ->paginate($request->integer('per_page', 10))
                ->withQueryString(),
        );
    }

    /**
     * Cancel your own redemption before collecting it. The points are
     * refunded.
     */
    public function cancel(Request $request, RewardRedemption $redemption, RewardService $rewards): RewardRedemptionResource
    {
        /** @var User $user */
        $user = $request->user();
        abort_unless($redemption->user_id === $user->id, 404);

        return new RewardRedemptionResource($rewards->cancel($redemption, $user)->load('reward'));
    }
}
