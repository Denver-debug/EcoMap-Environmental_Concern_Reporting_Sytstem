<?php

namespace App\Http\Controllers\Api\V1\Manage;

use App\Enums\ChallengeScope;
use App\Http\Controllers\Controller;
use App\Http\Resources\V1\ChallengeResource;
use App\Models\Challenge;
use App\Models\ChallengeParticipation;
use App\Models\ChallengeRevision;
use App\Models\EcoPointTransaction;
use App\Models\User;
use App\Services\Challenges\ChallengeLifecycleService;
use App\Services\Challenges\ChallengeService;
use App\Services\Jurisdiction;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;

/**
 * Lifecycle actions, duplication, and the audit views of a challenge:
 * participants, revisions, and rewards issued.
 */
class ChallengeActivityController extends Controller
{
    public function transition(Request $request, Challenge $challenge, ChallengeLifecycleService $lifecycle): ChallengeResource
    {
        Gate::authorize('update', $challenge);

        $validated = $request->validate([
            'action' => ['required', Rule::in(ChallengeLifecycleService::ACTIONS)],
        ]);

        /** @var User $user */
        $user = $request->user();
        $lifecycle->apply($challenge, $validated['action'], $user);

        return new ChallengeResource($challenge->fresh(['municipality:id,name,timezone', 'barangays:id,name', 'categories:id,name', 'rewardBadge']));
    }

    public function duplicate(Request $request, Challenge $challenge, ChallengeService $challenges): JsonResponse
    {
        Gate::authorize('view', $challenge);
        Gate::authorize('create', [Challenge::class, $challenge->scope, $challenge->municipality_id]);

        /** @var User $user */
        $user = $request->user();
        $copy = $challenges->duplicate($challenge, $user);

        return (new ChallengeResource($copy->load(['municipality:id,name,timezone', 'barangays:id,name', 'categories:id,name', 'rewardBadge'])))
            ->response()
            ->setStatusCode(201);
    }

    public function participants(Request $request, Challenge $challenge, Jurisdiction $jurisdiction): JsonResponse
    {
        Gate::authorize('view', $challenge);
        $request->validate(['per_page' => ['nullable', 'integer', 'min:1', 'max:100']]);

        /** @var User $user */
        $user = $request->user();
        $managed = $jurisdiction->managedMunicipalityIds($user);

        $participants = $challenge->participations()
            ->with(['user:id,name,municipality_id', 'barangay:id,name'])
            // MENRO administrators see only their residents in platform challenges.
            ->when($managed !== null && $challenge->scope === ChallengeScope::Platform,
                fn (Builder $local) => $local->whereHas('user', fn (Builder $resident) => $resident->whereIn('municipality_id', $managed ?? [])))
            ->orderByDesc('progress')
            ->orderBy('updated_at')
            ->paginate($request->integer('per_page', 25));

        return response()->json([
            'data' => $participants->getCollection()->map(fn (ChallengeParticipation $participation) => [
                'id' => $participation->id,
                'user' => ['id' => $participation->user->id, 'name' => $participation->user->name],
                'barangay' => $participation->barangay?->name,
                'progress' => $participation->progress,
                'target' => $challenge->target_value,
                'enrolled_at' => $participation->enrolled_at->toIso8601String(),
                'completed_at' => $participation->completed_at?->toIso8601String(),
                'rewarded_at' => $participation->rewarded_at?->toIso8601String(),
                'final_rank' => $participation->final_rank,
            ])->values(),
            'meta' => [
                'current_page' => $participants->currentPage(),
                'last_page' => $participants->lastPage(),
                'total' => $participants->total(),
            ],
        ]);
    }

    public function revisions(Challenge $challenge): JsonResponse
    {
        Gate::authorize('view', $challenge);

        return response()->json([
            'data' => $challenge->revisions()->with('changedBy:id,name')->limit(100)->get()->map(fn (ChallengeRevision $revision) => [
                'id' => $revision->id,
                'change_type' => $revision->change_type,
                'rules_version' => $revision->rules_version,
                'changed_by' => $revision->changedBy->name ?? 'System scheduler',
                'changes' => $revision->changes,
                'snapshot' => $revision->snapshot,
                'created_at' => $revision->created_at->toIso8601String(),
            ])->values(),
        ]);
    }

    public function rewards(Challenge $challenge): JsonResponse
    {
        Gate::authorize('view', $challenge);

        $points = $challenge->rewardTransactions()->with('user:id,name')->latest('created_at')->get();
        $badges = DB::table('user_badges')
            ->join('users', 'users.id', '=', 'user_badges.user_id')
            ->join('badges', 'badges.id', '=', 'user_badges.badge_id')
            ->where('user_badges.challenge_id', $challenge->id)
            ->orderByDesc('user_badges.earned_at')
            ->get(['users.name as user_name', 'badges.name as badge_name', 'user_badges.earned_at']);

        return response()->json(['data' => [
            'points_total' => (int) $points->sum('points'),
            'points' => $points->map(fn (EcoPointTransaction $transaction) => [
                'id' => $transaction->id,
                'user' => $transaction->user->name,
                'points' => $transaction->points,
                'reason' => $transaction->reason,
                'created_at' => $transaction->created_at->toIso8601String(),
            ])->values(),
            'badges' => $badges->map(fn (object $row) => [
                'user' => $row->user_name,
                'badge' => $row->badge_name,
                'earned_at' => $row->earned_at,
            ])->values(),
        ]]);
    }
}
