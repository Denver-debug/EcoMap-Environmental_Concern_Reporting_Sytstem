<?php

namespace App\Http\Controllers\Api\V1\Admin;

use App\Enums\PointEvent;
use App\Http\Controllers\Controller;
use App\Models\EcoPointTransaction;
use App\Models\Municipality;
use App\Models\PointRule;
use App\Models\User;
use App\Services\ActivityLogger;
use App\Services\Jurisdiction;
use App\Services\PointLedger;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;

/**
 * Configurable EcoPoints amounts and audited manual adjustments. Changing a
 * rule affects future events only; past ledger entries never change.
 */
class PointRuleController extends Controller
{
    public function __construct(private readonly Jurisdiction $jurisdiction) {}

    public function index(Request $request, PointLedger $ledger): JsonResponse
    {
        Gate::authorize('manage-office');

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

    public function upsert(Request $request, ActivityLogger $activity): JsonResponse
    {
        Gate::authorize('manage-office');

        $validated = $request->validate([
            'municipality_id' => ['nullable', 'integer', 'exists:municipalities,id'],
            'event' => ['required', Rule::enum(PointEvent::class)],
            'points' => ['required', 'integer', 'min:0', 'max:500'],
            'is_active' => ['required', 'boolean'],
        ]);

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
    public function adjust(Request $request, PointLedger $ledger): JsonResponse
    {
        Gate::authorize('manage-office');

        $validated = $request->validate([
            'user_id' => ['required', 'integer', 'exists:users,id'],
            'points' => ['required', 'integer', 'between:-1000,1000', 'not_in:0'],
            'reason' => ['required', 'string', 'min:5', 'max:250'],
        ]);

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
     * Recent manual adjustments within the user's scope.
     */
    public function adjustments(Request $request): JsonResponse
    {
        Gate::authorize('manage-office');

        /** @var User $user */
        $user = $request->user();
        $managed = $this->jurisdiction->managedMunicipalityIds($user);

        $entries = EcoPointTransaction::query()
            ->where('type', 'adjustment')
            ->when($managed !== null, fn ($query) => $query->whereIn('municipality_id', $managed ?? []))
            ->with(['user:id,name', 'createdBy:id,name'])
            ->latest('created_at')
            ->limit(50)
            ->get();

        return response()->json(['data' => $entries->map(fn (EcoPointTransaction $entry) => [
            'id' => $entry->id,
            'user' => $entry->user->name,
            'points' => $entry->points,
            'reason' => $entry->reason,
            'created_by' => $entry->createdBy?->name,
            'created_at' => $entry->created_at->toIso8601String(),
        ])->values()]);
    }
}
