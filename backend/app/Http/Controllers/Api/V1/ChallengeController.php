<?php

namespace App\Http\Controllers\Api\V1;

use App\Enums\ChallengeScope;
use App\Enums\ChallengeStatus;
use App\Enums\ChallengeType;
use App\Enums\GalleryAuthorType;
use App\Enums\GalleryPostStatus;
use App\Enums\ScoringMethod;
use App\Http\Resources\V1\ChallengeResource;
use App\Models\Barangay;
use App\Models\Challenge;
use App\Models\ChallengeParticipation;
use App\Models\ChallengeProgressEvent;
use App\Models\GalleryPost;
use App\Models\User;
use App\Services\Challenges\ChallengeLifecycleService;
use App\Services\Challenges\ChallengeRewardService;
use App\Services\GalleryService;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Http\Response;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/**
 * @group Challenges
 *
 * Community view of challenges and missions open to the user.
 */
class ChallengeController extends ApiController
{
    public function index(Request $request, ChallengeLifecycleService $lifecycle): AnonymousResourceCollection
    {
        $request->validate([
            'filter' => ['nullable', Rule::in(['active', 'upcoming', 'completed', 'mine', 'all'])],
            'type' => ['nullable', Rule::enum(ChallengeType::class)],
            'per_page' => ['nullable', 'integer', 'min:1', 'max:50'],
        ]);
        $lifecycle->syncDue();

        /** @var User $user */
        $user = $request->user();

        $query = Challenge::query()
            ->whereIn('status', ChallengeStatus::participantVisible())
            ->where(fn (Builder $open) => $open
                ->where('scope', ChallengeScope::Platform)
                ->when($user->municipality_id !== null, fn (Builder $local) => $local->orWhere('municipality_id', $user->municipality_id)))
            ->with(['municipality:id,name,timezone', 'barangays:id,name', 'categories:id,name', 'rewardBadge', 'participations' => fn ($participation) => $participation->where('user_id', $user->id)])
            ->withCount('participations');

        match ($request->string('filter', 'all')->toString()) {
            'active' => $query->whereIn('status', [ChallengeStatus::Active, ChallengeStatus::Paused]),
            'upcoming' => $query->where('status', ChallengeStatus::Scheduled),
            'completed' => $query->where('status', ChallengeStatus::Completed),
            'mine' => $query->whereHas('participations', fn (Builder $mine) => $mine->where('user_id', $user->id)),
            default => null,
        };

        $query->when($request->filled('type'), fn (Builder $typed) => $typed->where('type', $request->string('type')->toString()));

        return ChallengeResource::collection(
            $query->orderByRaw("CASE status WHEN 'active' THEN 0 WHEN 'paused' THEN 1 WHEN 'scheduled' THEN 2 ELSE 3 END")
                ->orderBy('ends_at')
                ->paginate($request->integer('per_page', 12))
                ->withQueryString(),
        );
    }

    public function show(Request $request, Challenge $challenge, ChallengeLifecycleService $lifecycle, ChallengeRewardService $rewards, GalleryService $gallery): JsonResponse
    {
        $lifecycle->syncDue();
        $challenge->refresh();

        /** @var User $user */
        $user = $request->user();
        abort_unless($this->isAble('participate', $challenge), 404);

        $challenge->load(['municipality:id,name,timezone', 'barangays:id,name', 'categories:id,name', 'rewardBadge', 'participations' => fn ($participation) => $participation->where('user_id', $user->id), ...ChallengeResource::WINNER_RELATIONS])
            ->loadCount('participations');

        $leaders = $challenge->participations()
            ->where('progress', '>', 0)
            ->with('user:id,name')
            ->orderByDesc('progress')
            ->orderBy('updated_at')
            ->limit(10)
            ->get()
            ->values()
            ->map(fn (ChallengeParticipation $participation, int $index) => [
                'rank' => $participation->final_rank ?? $index + 1,
                'name' => $participation->user->publicName(),
                'progress' => $participation->progress,
                'is_me' => $participation->user_id === $user->id,
                'completed' => $participation->completed_at !== null,
            ]);

        // What counted: a report, an approved clean-up post, or an event check-in.
        $myEvents = ChallengeProgressEvent::query()
            ->where('challenge_id', $challenge->id)
            ->where('user_id', $user->id)
            ->with(['concern:id,reference', 'post:id,title', 'event:id,title'])
            ->orderByDesc('occurred_at')
            ->get()
            ->map(fn (ChallengeProgressEvent $event) => [
                'kind' => match (true) {
                    $event->gallery_post_id !== null => 'clean_up',
                    $event->eco_event_id !== null => 'event',
                    default => 'report',
                },
                'concern_id' => $event->environmental_concern_id,
                'reference' => $event->concern?->reference,
                'gallery_post_id' => $event->gallery_post_id,
                'eco_event_id' => $event->eco_event_id,
                'label' => $event->concern?->reference ?? $event->post?->title ?? $event->event?->title ?? 'Removed record',
                'occurred_at' => $event->occurred_at->toIso8601String(),
            ]);

        return response()->json(['data' => [
            ...(new ChallengeResource($challenge))->resolve($request),
            'leaderboard' => $challenge->isContest() ? [] : $leaders,
            'barangay_standings' => $challenge->scoring_method === ScoringMethod::RankedBarangay || $challenge->type === ChallengeType::BarangayEco
                ? $rewards->barangayStandings($challenge)
                : [],
            'my_contributions' => $myEvents,
            ...($challenge->isContest() ? $this->contestDetails($challenge, $user, $gallery) : []),
        ]]);
    }

    /**
     * How many entries the contest has, the viewer's own entries, and
     * whether (and as whom) they can enter now.
     *
     * @return array<string, mixed>
     */
    private function contestDetails(Challenge $challenge, User $user, GalleryService $gallery): array
    {
        // Barangay contests: the first barangay of the contest's municipality the viewer represents.
        $representing = $challenge->isBarangayContest()
            ? Barangay::query()->whereKey($user->representedBarangayIds())
                ->when($challenge->municipality_id !== null, fn (Builder $local) => $local->where('municipality_id', $challenge->municipality_id))
                ->orderBy('name')
                ->first(['id', 'name', 'municipality_id'])
            : null;

        $as = $challenge->isBarangayContest() ? GalleryAuthorType::Barangay : GalleryAuthorType::Resident;
        $municipalityId = $representing->municipality_id ?? $user->municipality_id;
        $barangayId = $representing->id ?? $user->barangay_id;
        $problem = $gallery->entryProblem($challenge, $user, $as, $municipalityId, $barangayId);

        return [
            'entries_count' => $challenge->entries()->where('status', GalleryPostStatus::Approved)->count(),
            'my_entries' => $challenge->entries()
                ->where('user_id', $user->id)
                ->latest('created_at')
                ->get(['id', 'title', 'status', 'contest_rank', 'review_note', 'created_at'])
                ->map(fn (GalleryPost $post) => [
                    'id' => $post->id,
                    'title' => $post->title,
                    'status' => ['value' => $post->status->value, 'label' => $post->status->label()],
                    'contest_rank' => $post->contest_rank,
                    'review_note' => $post->review_note,
                    'created_at' => $post->created_at?->toIso8601String(),
                ]),
            'entry' => [
                'open' => $problem === null,
                'message' => $problem,
                'as' => $as->value,
                'barangay' => $representing ? ['id' => $representing->id, 'name' => $representing->name] : null,
                'remaining' => max(0, $challenge->entryLimit() - $gallery->entriesUsed($challenge, $user, $barangayId)),
            ],
        ];
    }

    public function enroll(Request $request, Challenge $challenge): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();
        abort_unless($this->isAble('participate', $challenge), 404);

        if (! in_array($challenge->status, [ChallengeStatus::Scheduled, ChallengeStatus::Active], true)) {
            throw ValidationException::withMessages(['challenge' => 'Enrollment is open only for scheduled or active challenges.']);
        }

        $participation = ChallengeParticipation::query()->firstOrCreate(
            ['challenge_id' => $challenge->id, 'user_id' => $user->id],
            ['barangay_id' => $user->barangay_id, 'enrolled_at' => now()],
        );

        return response()->json(['data' => [
            'id' => $participation->id,
            'progress' => $participation->progress,
            'enrolled_at' => $participation->enrolled_at->toIso8601String(),
        ]], $participation->wasRecentlyCreated ? 201 : 200);
    }

    public function withdraw(Request $request, Challenge $challenge): Response
    {
        /** @var User $user */
        $user = $request->user();
        abort_unless($this->isAble('participate', $challenge), 404);

        $participation = $challenge->participations()->where('user_id', $user->id)->firstOrFail();

        if ($participation->progress > 0 || $challenge->status === ChallengeStatus::Completed) {
            throw ValidationException::withMessages(['challenge' => 'You can leave a challenge only before any progress is recorded.']);
        }

        $participation->delete();

        return response()->noContent();
    }
}
