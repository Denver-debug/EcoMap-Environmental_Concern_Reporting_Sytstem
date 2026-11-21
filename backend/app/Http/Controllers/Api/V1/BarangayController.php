<?php

namespace App\Http\Controllers\Api\V1;

use App\Enums\ChallengeEntrant;
use App\Enums\ChallengeScope;
use App\Enums\ChallengeStatus;
use App\Enums\ChallengeType;
use App\Enums\RoleSlug;
use App\Enums\ScoringMethod;
use App\Enums\UserStatus;
use App\Http\Resources\V1\ChallengeResource;
use App\Http\Resources\V1\GalleryPostResource;
use App\Models\Barangay;
use App\Models\Challenge;
use App\Models\ChallengeWinner;
use App\Models\GalleryPost;
use App\Models\Municipality;
use App\Models\User;
use App\Services\Leaderboard;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

/**
 * @group Barangays
 *
 * Barangay pages: how each barangay of a municipality is doing (eco score
 * from verified reports, approved clean-ups, and event check-ins), its
 * trophies from barangay challenges and contests, and its recent
 * clean-ups. Only aggregate figures and public display names are shown.
 */
class BarangayController extends ApiController
{
    /**
     * Every active barangay of a municipality (the user's own by default),
     * ranked by eco score for the period. Barangays with no activity yet
     * are listed after the ranked ones.
     *
     * @queryParam municipality_id integer An active municipality. Example: 1
     * @queryParam period string week, month, year, or all. Defaults to month. Example: month
     */
    public function index(Request $request, Leaderboard $leaderboard): JsonResponse
    {
        $validated = $request->validate([
            'municipality_id' => ['nullable', 'integer', Rule::exists('municipalities', 'id')->where('is_active', true)],
            'period' => ['nullable', Rule::in(Leaderboard::PERIODS)],
        ]);

        /** @var User $user */
        $user = $request->user();
        $municipality = $this->municipalityFor($request, $user);
        $period = $validated['period'] ?? 'month';
        $from = $leaderboard->periodStart($period);

        $scores = collect($leaderboard->barangayScores($municipality->id, $from))->keyBy('barangay_id');
        $trophies = ChallengeWinner::query()
            ->whereNotNull('barangay_id')
            ->whereHas('barangay', fn (Builder $barangay) => $barangay->where('municipality_id', $municipality->id))
            // "rank" is a reserved word in MySQL 8, so the grammar quotes it.
            ->selectRaw(sprintf('barangay_id, COUNT(*) as total, SUM(CASE WHEN %s = 1 THEN 1 ELSE 0 END) as wins', DB::getQueryGrammar()->wrap('rank')))
            ->groupBy('barangay_id')
            ->get()
            ->keyBy('barangay_id');

        $barangays = Barangay::query()->where('municipality_id', $municipality->id)->active()->orderBy('name')->get(['id', 'name']);
        $unranked = $scores->count();

        $rows = $barangays->map(function (Barangay $barangay) use ($scores, $trophies, &$unranked, $user) {
            $score = $scores->get($barangay->id);

            return [
                'rank' => $score['rank'] ?? ++$unranked,
                'barangay_id' => $barangay->id,
                'name' => $barangay->name,
                'score' => $score['score'] ?? 0,
                'verified_reports' => $score['verified_reports'] ?? 0,
                'clean_ups' => $score['clean_ups'] ?? 0,
                'event_check_ins' => $score['event_check_ins'] ?? 0,
                'contributors' => $score['contributors'] ?? 0,
                'trophies' => (int) ($trophies->get($barangay->id)?->getAttribute('total') ?? 0),
                'wins' => (int) ($trophies->get($barangay->id)?->getAttribute('wins') ?? 0),
                'is_mine' => $user->barangay_id === $barangay->id,
                'represented' => $user->representsBarangay($barangay->id),
            ];
        })->sortBy('rank')->values();

        return response()->json(['data' => [
            'municipality' => ['id' => $municipality->id, 'name' => $municipality->name],
            'period' => $period,
            'from' => $from?->toIso8601String(),
            'barangays' => $rows,
        ]]);
    }

    /**
     * One barangay's page: standing this month and overall, trophies,
     * barangay officials (public names), recent approved clean-ups, and the
     * challenges it can take part in.
     */
    public function show(Request $request, Barangay $barangay, Leaderboard $leaderboard): JsonResponse
    {
        $barangay->load('municipality:id,name,is_active');
        abort_unless($barangay->is_active && $barangay->municipality->is_active, 404);

        /** @var User $user */
        $user = $request->user();

        $standing = function (?string $period) use ($leaderboard, $barangay) {
            $scores = $leaderboard->barangayScores($barangay->municipality_id, $period ? $leaderboard->periodStart($period) : null);
            $row = collect($scores)->firstWhere('barangay_id', $barangay->id);

            return [
                'rank' => $row['rank'] ?? null,
                'ranked' => count($scores),
                'score' => $row['score'] ?? 0,
                'verified_reports' => $row['verified_reports'] ?? 0,
                'clean_ups' => $row['clean_ups'] ?? 0,
                'event_check_ins' => $row['event_check_ins'] ?? 0,
                'contributors' => $row['contributors'] ?? 0,
            ];
        };

        $trophies = ChallengeWinner::query()
            ->where('barangay_id', $barangay->id)
            ->with('challenge:id,title,type')
            ->orderByDesc('awarded_at')
            ->limit(20)
            ->get()
            ->map(fn (ChallengeWinner $winner) => [
                'challenge' => ['id' => $winner->challenge->id, 'title' => $winner->challenge->title, 'type' => $winner->challenge->type->label()],
                'rank' => $winner->rank,
                'awarded_at' => $winner->awarded_at->toIso8601String(),
            ]);

        $officials = User::query()
            ->where('status', UserStatus::Active)
            ->whereHas('roleAssignments', fn (Builder $assignment) => $assignment
                ->where('barangay_id', $barangay->id)
                ->whereHas('role', fn (Builder $role) => $role->where('slug', RoleSlug::BarangayOfficial)))
            ->orderBy('name')
            ->get(['id', 'name'])
            ->map(fn (User $official) => $official->publicName());

        $posts = GalleryPost::query()
            ->published()
            ->where('barangay_id', $barangay->id)
            ->with([...GalleryPostResource::RELATIONS, 'user:id,name'])
            ->withCount('cheeredBy as cheers_count')
            ->latest('published_at')
            ->latest('id')
            ->limit(6)
            ->get();

        $challenges = Challenge::query()
            ->whereIn('status', [ChallengeStatus::Scheduled, ChallengeStatus::Active])
            ->where('municipality_id', $barangay->municipality_id)
            ->where(fn (Builder $open) => $open
                ->whereHas('barangays', fn (Builder $selected) => $selected->whereKey($barangay->id))
                ->orWhere(fn (Builder $everyBarangay) => $everyBarangay
                    ->where('scope', ChallengeScope::Municipality)
                    ->where(fn (Builder $compared) => $compared
                        ->where('type', ChallengeType::BarangayEco)
                        ->orWhere('scoring_method', ScoringMethod::RankedBarangay)
                        ->orWhere('entrant_type', ChallengeEntrant::Barangay))))
            ->with(['municipality:id,name,timezone', 'rewardBadge'])
            ->orderBy('ends_at')
            ->limit(4)
            ->get();

        return response()->json(['data' => [
            'id' => $barangay->id,
            'name' => $barangay->name,
            'municipality' => ['id' => $barangay->municipality->id, 'name' => $barangay->municipality->name],
            'standing' => ['month' => $standing('month'), 'all' => $standing(null)],
            'trophies' => $trophies,
            'officials' => $officials,
            'residents' => User::query()->where('barangay_id', $barangay->id)->where('status', UserStatus::Active)->count(),
            'recent_posts' => GalleryPostResource::collection($posts)->resolve($request),
            'challenges' => ChallengeResource::collection($challenges)->resolve($request),
            'is_mine' => $user->barangay_id === $barangay->id,
            'represented' => $user->representsBarangay($barangay->id),
        ]]);
    }

    private function municipalityFor(Request $request, User $user): Municipality
    {
        $municipalityId = $request->filled('municipality_id')
            ? $request->integer('municipality_id')
            : ($user->municipality_id ?? Municipality::query()->where('slug', config('ecomap.default_municipality_slug'))->value('id'));
        $municipality = is_numeric($municipalityId) ? Municipality::query()->find((int) $municipalityId, ['id', 'name']) : null;
        abort_if($municipality === null, 404, 'No municipality is available.');

        return $municipality;
    }
}
