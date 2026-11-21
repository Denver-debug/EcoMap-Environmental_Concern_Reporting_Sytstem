<?php

namespace App\Http\Controllers\Api\V1\Manage;

use App\Enums\ChallengeScope;
use App\Enums\GalleryPostStatus;
use App\Http\Controllers\Api\V1\ApiController;
use App\Http\Requests\Api\V1\Manage\StoreChallengeTransitionRequest;
use App\Http\Requests\Api\V1\Manage\StoreChallengeWinnersRequest;
use App\Http\Resources\V1\ChallengeResource;
use App\Http\Resources\V1\GalleryPostResource;
use App\Models\Challenge;
use App\Models\ChallengeParticipation;
use App\Models\ChallengeRevision;
use App\Models\EcoPointTransaction;
use App\Models\User;
use App\Services\Challenges\ChallengeLifecycleService;
use App\Services\Challenges\ChallengeService;
use App\Services\Challenges\ContestService;
use App\Services\Jurisdiction;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\DB;

/**
 * @group Challenge Management
 *
 * Lifecycle actions, duplication, and the audit views of a challenge:
 * participants, revisions, and rewards issued.
 */
class ChallengeActivityController extends ApiController
{
    public function transition(StoreChallengeTransitionRequest $request, Challenge $challenge, ChallengeLifecycleService $lifecycle): ChallengeResource
    {
        $validated = $request->validated();

        /** @var User $user */
        $user = $request->user();
        $lifecycle->apply($challenge, $validated['action'], $user);

        return new ChallengeResource($challenge->fresh(['municipality:id,name,timezone', 'barangays:id,name', 'categories:id,name', 'rewardBadge']));
    }

    /**
     * A photo contest's approved entries for judging, most cheered first.
     *
     * @queryParam per_page integer Entries per page, 1 to 48. Example: 24
     */
    public function entries(Request $request, Challenge $challenge): AnonymousResourceCollection
    {
        $this->authorize('view', $challenge);
        $request->validate(['per_page' => ['nullable', 'integer', 'min:1', 'max:48']]);

        $entries = $challenge->entries()
            ->where('status', GalleryPostStatus::Approved)
            ->with([...GalleryPostResource::RELATIONS, 'user:id,name'])
            ->withCount('cheeredBy as cheers_count')
            ->orderByDesc('cheers_count')
            ->orderBy('published_at')
            ->orderBy('id')
            ->paginate($request->integer('per_page', 24));

        return GalleryPostResource::collection($entries);
    }

    /**
     * Announce a photo contest's winners, first place first. Once only:
     * winners are rewarded and notified, and the result is recorded.
     */
    public function announceWinners(StoreChallengeWinnersRequest $request, Challenge $challenge, ContestService $contests): ChallengeResource
    {
        /** @var User $user */
        $user = $request->user();
        $contests->announceWinners($challenge, $request->postIds(), $user);

        return new ChallengeResource($challenge->fresh(['municipality:id,name,timezone', 'barangays:id,name', 'categories:id,name', 'rewardBadge', ...ChallengeResource::WINNER_RELATIONS]));
    }

    public function duplicate(Request $request, Challenge $challenge, ChallengeService $challenges): JsonResponse
    {
        $this->authorize('view', $challenge);
        $this->authorize('create', [Challenge::class, $challenge->scope, $challenge->municipality_id]);

        /** @var User $user */
        $user = $request->user();
        $copy = $challenges->duplicate($challenge, $user);

        return (new ChallengeResource($copy->load(['municipality:id,name,timezone', 'barangays:id,name', 'categories:id,name', 'rewardBadge'])))
            ->response()
            ->setStatusCode(201);
    }

    public function participants(Request $request, Challenge $challenge, Jurisdiction $jurisdiction): JsonResponse
    {
        $this->authorize('view', $challenge);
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
            'meta' => $this->paginationMeta($participants),
        ]);
    }

    /**
     * Revision history, newest first, including the completion snapshot.
     *
     * @queryParam page integer Page of revisions. Example: 1
     * @queryParam per_page integer Revisions per page, 1 to 50. Defaults to 10. Example: 10
     */
    public function revisions(Request $request, Challenge $challenge): JsonResponse
    {
        $this->authorize('view', $challenge);
        // Query parameters (Scribe documents these rules as query, not body, fields).
        $request->validate(['per_page' => ['nullable', 'integer', 'min:1', 'max:50']]);

        $revisions = $challenge->revisions()->with('changedBy:id,name')->paginate($request->integer('per_page', 10));

        return response()->json([
            'data' => $revisions->getCollection()->map(fn (ChallengeRevision $revision) => [
                'id' => $revision->id,
                'change_type' => $revision->change_type,
                'rules_version' => $revision->rules_version,
                'changed_by' => $revision->changedBy->name ?? 'System scheduler',
                'changes' => $revision->changes,
                'snapshot' => $revision->snapshot,
                'created_at' => $revision->created_at->toIso8601String(),
            ])->values(),
            'meta' => $this->paginationMeta($revisions),
        ]);
    }

    /**
     * EcoPoints and badges issued by the challenge. The two lists page
     * independently (`points_page`, `badges_page`); the totals cover all of them.
     *
     * @queryParam points_page integer Page of point rewards. Example: 1
     * @queryParam badges_page integer Page of badge awards. Example: 1
     * @queryParam per_page integer Entries per page for both lists, 1 to 50. Defaults to 10. Example: 10
     */
    public function rewards(Request $request, Challenge $challenge): JsonResponse
    {
        $this->authorize('view', $challenge);
        // Query parameters (Scribe documents these rules as query, not body, fields).
        $request->validate([
            'points_page' => ['nullable', 'integer', 'min:1'],
            'badges_page' => ['nullable', 'integer', 'min:1'],
            'per_page' => ['nullable', 'integer', 'min:1', 'max:50'],
        ]);
        $perPage = $request->integer('per_page', 10);
        $badgesPage = $request->integer('badges_page', 1);

        $points = $challenge->rewardTransactions()
            ->with('user:id,name')
            ->latest('created_at')
            ->latest('id')
            ->paginate($perPage, ['*'], 'points_page');
        $badgeAwards = DB::table('user_badges')
            ->join('users', 'users.id', '=', 'user_badges.user_id')
            ->join('badges', 'badges.id', '=', 'user_badges.badge_id')
            ->where('user_badges.challenge_id', $challenge->id);
        $badges = new LengthAwarePaginator(
            (clone $badgeAwards)
                ->orderByDesc('user_badges.earned_at')
                ->orderByDesc('user_badges.id')
                ->forPage($badgesPage, $perPage)
                ->get(['users.name as user_name', 'badges.name as badge_name', 'user_badges.earned_at'])
                ->map(fn (object $row) => [
                    'user' => $row->user_name,
                    'badge' => $row->badge_name,
                    'earned_at' => $row->earned_at,
                ])
                ->all(),
            $badgeAwards->count(),
            $perPage,
            $badgesPage,
        );

        return response()->json([
            'data' => [
                'points_total' => (int) $challenge->rewardTransactions()->sum('points'),
                'points' => $points->getCollection()->map(fn (EcoPointTransaction $transaction) => [
                    'id' => $transaction->id,
                    'user' => $transaction->user->name,
                    'points' => $transaction->points,
                    'reason' => $transaction->reason,
                    'created_at' => $transaction->created_at->toIso8601String(),
                ])->values(),
                'badges' => $badges->items(),
            ],
            'meta' => [
                'points' => $this->paginationMeta($points),
                'badges' => $this->paginationMeta($badges),
            ],
        ]);
    }
}
