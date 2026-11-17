<?php

namespace App\Http\Controllers\Api\V1\Admin;

use App\Enums\PointEvent;
use App\Http\Controllers\Api\V1\ApiController;
use App\Http\Requests\Api\V1\Admin\ReplacePointRuleRequest;
use App\Http\Requests\Api\V1\Admin\StorePointAdjustmentRequest;
use App\Models\EcoPointTransaction;
use App\Models\Municipality;
use App\Models\PointRule;
use App\Models\User;
use App\Permissions\V1\Abilities;
use App\Services\ActivityLogger;
use App\Services\Jurisdiction;
use App\Services\PointLedger;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/**
 * @group Administration
 *
 * Configurable EcoPoints amounts and audited manual adjustments. Changing a
 * rule affects future events only; past ledger entries never change.
 */
class PointRuleController extends ApiController
{
    public function __construct(private readonly Jurisdiction $jurisdiction) {}

    public function index(Request $request, PointLedger $ledger): JsonResponse
    {
        $this->authorize(Abilities::ManageOffice);

        /** @var User $user */
        $user = $request->user();
        $managed = $this->jurisdiction->managedMunicipalityIds($user);

        $municipalities = Municipality::query()
            ->when($managed !== null, fn ($query) => $query->whereIn('id', $managed ?? []))
            ->orderBy('name')
            ->get(['id', 'name']);

        $rules = PointRule::query()->get()->groupBy(fn (PointRule $rule) => $rule->municipality_id ?? 0);
        $present = fn (?int $municipalityId) => array_map(function (PointEvent $event) use ($rules, $municipalityId, $ledger) {
            /** @var PointRule|null $rule */
            $rule = ($rules[$municipalityId ?? 0] ?? collect())->firstWhere('event', $event);

            return [
                'event' => $event->value,
                'label' => $event->label(),
                'configured' => $rule !== null,
                'points' => $rule?->points,
                'is_active' => $rule?->is_active,
                'effective_points' => $ledger->pointsFor($event, $municipalityId),
            ];
        }, PointEvent::cases());

        return response()->json(['data' => [
            'platform' => $present(null),
            'can_edit_platform' => $user->isSystemAdmin(),
            'municipalities' => $municipalities->map(fn (Municipality $municipality) => [
                'id' => $municipality->id,
                'name' => $municipality->name,
                'rules' => $present($municipality->id),
            ])->values(),
        ]]);
    }

    public function replace(ReplacePointRuleRequest $request, ActivityLogger $activity): JsonResponse
    {
        $validated = $request->validated();

        /** @var User $user */
        $user = $request->user();
        $municipalityId = $request->filled('municipality_id') ? $request->integer('municipality_id') : null;

        $allowed = $municipalityId === null
            ? $user->isSystemAdmin()
            : $this->jurisdiction->managesMunicipality($user, $municipalityId);
        abort_unless($allowed, 403, 'You cannot change point rules for this scope.');

        $rule = PointRule::query()->updateOrCreate(
            ['municipality_id' => $municipalityId, 'event' => $validated['event']],
            ['points' => $validated['points'], 'is_active' => $validated['is_active']],
        );

        $activity->log('point_rule.updated', $rule, [
            'event' => $validated['event'],
            'points' => $validated['points'],
            'is_active' => (bool) $validated['is_active'],
        ], $user, $municipalityId);

        return response()->json(['data' => [
            'id' => $rule->id,
            'municipality_id' => $rule->municipality_id,
            'event' => $rule->event->value,
            'points' => $rule->points,
            'is_active' => $rule->is_active,
        ]]);
    }

    /**
     * Signed manual correction with a mandatory reason.
     */
    public function adjust(StorePointAdjustmentRequest $request, PointLedger $ledger): JsonResponse
    {
        $validated = $request->validated();

        /** @var User $actor */
        $actor = $request->user();
        $target = User::query()->findOrFail($request->integer('user_id'));

        abort_unless(
            $actor->isSystemAdmin() || $this->jurisdiction->managesMunicipality($actor, $target->municipality_id),
            403,
            'You can adjust points only for residents of your municipality.',
        );

        $transaction = $ledger->adjust($target, $request->integer('points'), $validated['reason'], $actor);

        return response()->json(['data' => [
            'id' => $transaction->id,
            'user_id' => $target->id,
            'points' => $transaction->points,
            'reason' => $transaction->reason,
            'balance' => $ledger->balance($target),
        ]], 201);
    }

    /**
     * Manual adjustments within the user's scope, newest first.
     *
     * @queryParam page integer Page of adjustments. Example: 1
     * @queryParam per_page integer Adjustments per page, 1 to 50. Defaults to 8. Example: 8
     */
    public function adjustments(Request $request): JsonResponse
    {
        $this->authorize(Abilities::ManageOffice);
        // Query parameters (Scribe documents these rules as query, not body, fields).
        $request->validate(['per_page' => ['nullable', 'integer', 'min:1', 'max:50']]);

        /** @var User $user */
        $user = $request->user();
        $managed = $this->jurisdiction->managedMunicipalityIds($user);

        $entries = EcoPointTransaction::query()
            ->where('type', 'adjustment')
            ->when($managed !== null, fn ($query) => $query->whereIn('municipality_id', $managed ?? []))
            ->with(['user:id,name', 'createdBy:id,name'])
            ->latest('created_at')
            ->latest('id')
            ->paginate($request->integer('per_page', 8));

        return response()->json([
            'data' => $entries->getCollection()->map(fn (EcoPointTransaction $entry) => [
                'id' => $entry->id,
                'user' => $entry->user->name,
                'points' => $entry->points,
                'reason' => $entry->reason,
                'created_by' => $entry->createdBy?->name,
                'created_at' => $entry->created_at->toIso8601String(),
            ])->values(),
            'meta' => $this->paginationMeta($entries),
        ]);
    }
}
