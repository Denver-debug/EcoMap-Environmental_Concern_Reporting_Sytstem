<?php

namespace App\Http\Controllers\Api\V1;

use App\Enums\BadgeCriteria;
use App\Http\Resources\V1\BadgeResource;
use App\Http\Resources\V1\PointTransactionResource;
use App\Models\Badge;
use App\Models\Municipality;
use App\Models\User;
use App\Services\BadgeEvaluator;
use App\Services\Leaderboard;
use App\Services\PointLedger;
use App\Support\EcoLevel;
use Carbon\CarbonImmutable;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

/**
 * @group EcoPoints and Badges
 */
class GamificationController extends ApiController
{
    /**
     * EcoPoints balance, recent activity, and badge progress for the user.
     */
    public function summary(Request $request, PointLedger $ledger, BadgeEvaluator $badges): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();

        $metrics = $badges->metrics($user);
        $earned = DB::table('user_badges')->where('user_id', $user->id)->pluck('earned_at', 'badge_id');

        $badgeProgress = Badge::query()->active()->orderBy('threshold')->get()->map(fn (Badge $badge) => [
            ...(new BadgeResource($badge))->resolve($request),
            'earned_at' => isset($earned[$badge->id]) ? CarbonImmutable::parse((string) $earned[$badge->id])->toIso8601String() : null,
            'progress' => $badge->criteria_type === BadgeCriteria::Manual ? null : min($metrics[$badge->criteria_type->value] ?? 0, $badge->threshold),
        ])->values();

        return response()->json(['data' => [
            'balance' => $ledger->balance($user),
            // Grows with points earned over time; never goes down.
            'level' => EcoLevel::for($metrics[BadgeCriteria::PointsEarned->value]),
            'verified_reports' => $metrics[BadgeCriteria::VerifiedReports->value],
            'resolved_reports' => $metrics[BadgeCriteria::ResolvedReports->value],
            'challenges_completed' => $metrics[BadgeCriteria::ChallengesCompleted->value],
            'events_attended' => $metrics[BadgeCriteria::EventsAttended->value],
            'clean_ups' => $metrics[BadgeCriteria::CleanupsApproved->value],
            'contest_wins' => $metrics[BadgeCriteria::ContestWins->value],
            'badges' => $badgeProgress,
            'recent_transactions' => PointTransactionResource::collection(
                $user->pointTransactions()->with(['concern:id,reference', 'challenge:id,title', 'ecoEvent:id,title', 'galleryPost:id,title'])->latest('created_at')->latest('id')->limit(5)->get(),
            ),
        ]]);
    }

    public function transactions(Request $request): AnonymousResourceCollection
    {
        $request->validate(['per_page' => ['nullable', 'integer', 'min:1', 'max:50']]);

        /** @var User $user */
        $user = $request->user();

        return PointTransactionResource::collection(
            $user->pointTransactions()
                ->with(['concern:id,reference', 'challenge:id,title', 'ecoEvent:id,title', 'galleryPost:id,title'])
                ->latest('created_at')
                ->latest('id')
                ->paginate($request->integer('per_page', 15))
                ->withQueryString(),
        );
    }

    public function badges(Request $request): AnonymousResourceCollection
    {
        return BadgeResource::collection(Badge::query()->active()->orderBy('threshold')->get());
    }

    /**
     * Individual or barangay leaderboard for one municipality, one page of
     * ranks at a time. `data.me` is the viewer's own rank on any page.
     *
     * @queryParam type string `individual` or `barangay`. Defaults to individual. Example: barangay
     * @queryParam period string `week`, `month`, `year`, or `all`. Defaults to month. Example: all
     * @queryParam municipality_id integer An active municipality. Defaults to the user's own. Example: 1
     * @queryParam page integer Page of ranks. Example: 2
     * @queryParam per_page integer Ranks per page, 1 to 50. Defaults to 10. Example: 10
     */
    public function leaderboard(Request $request, Leaderboard $leaderboard): JsonResponse
    {
        // Query parameters (Scribe documents these rules as query, not body, fields).
        $validated = $request->validate([
            'type' => ['nullable', Rule::in(['individual', 'barangay'])],
            'period' => ['nullable', Rule::in(Leaderboard::PERIODS)],
            'municipality_id' => ['nullable', 'integer', Rule::exists('municipalities', 'id')->where('is_active', true)],
            'page' => ['nullable', 'integer', 'min:1'],
            'per_page' => ['nullable', 'integer', 'min:1', 'max:50'],
        ]);

        /** @var User $user */
        $user = $request->user();

        $municipalityId = $request->filled('municipality_id')
            ? $request->integer('municipality_id')
            : ($user->municipality_id ?? Municipality::query()->where('slug', config('ecomap.default_municipality_slug'))->value('id'));
        $municipality = is_numeric($municipalityId) ? Municipality::query()->find((int) $municipalityId, ['id', 'name']) : null;
        abort_if($municipality === null, 404, 'No municipality is available for this leaderboard.');

        $type = $validated['type'] ?? 'individual';
        $period = $validated['period'] ?? 'month';
        $from = $leaderboard->periodStart($period);
        $page = $request->integer('page', 1);
        $perPage = $request->integer('per_page', 10);

        $ranking = $type === 'barangay'
            ? ['entries' => $leaderboard->barangays($municipality->id, $from, $page, $perPage)]
            : $leaderboard->individual($municipality->id, $from, $user, $page, $perPage);

        return response()->json([
            'data' => [
                'type' => $type,
                'period' => $period,
                'from' => $from?->toIso8601String(),
                'municipality' => ['id' => $municipality->id, 'name' => $municipality->name],
                ...$ranking,
                'entries' => $ranking['entries']->items(),
            ],
            'meta' => $this->paginationMeta($ranking['entries']),
        ]);
    }
}
