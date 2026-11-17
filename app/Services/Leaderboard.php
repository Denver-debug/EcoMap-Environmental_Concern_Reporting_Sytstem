<?php

namespace App\Services;

use App\Enums\ConcernStatus;
use App\Enums\UserStatus;
use App\Models\Barangay;
use App\Models\EcoPointTransaction;
use App\Models\EnvironmentalConcern;
use App\Models\User;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;
use Illuminate\Pagination\LengthAwarePaginator;

/**
 * Municipality leaderboards built from the ledger and verified reports.
 * Only public display names are exposed. Ranks are computed over the whole
 * period; each call returns one page of them.
 */
class Leaderboard
{
    /**
     * @var list<string>
     */
    public const PERIODS = ['week', 'month', 'year', 'all'];

    public function periodStart(string $period): ?CarbonInterface
    {
        $now = CarbonImmutable::now();

        return match ($period) {
            'week' => $now->startOfWeek(),
            'month' => $now->startOfMonth(),
            'year' => $now->startOfYear(),
            default => null,
        };
    }

    /**
     * @return array{entries: LengthAwarePaginator<int, array{rank: int, user_id: int, name: string, points: int, is_me: bool}>, me: array{rank: int|null, points: int}}
     */
    public function individual(int $municipalityId, ?CarbonInterface $from, User $viewer, int $page = 1, int $perPage = 10): array
    {
        $totals = EcoPointTransaction::query()
            ->where('municipality_id', $municipalityId)
            ->when($from, fn ($query) => $query->where('created_at', '>=', $from))
            ->whereHas('user', fn ($user) => $user->where('status', UserStatus::Active))
            ->selectRaw('user_id, SUM(points) as total')
            ->groupBy('user_id')
            ->havingRaw('SUM(points) > 0')
            ->orderByDesc('total')
            ->orderBy('user_id')
            ->get();

        // forPage() keeps the collection keys, so each key is the row's position in the full ranking.
        $rows = $totals->forPage($page, $perPage);
        $names = User::query()->whereIn('id', $rows->pluck('user_id'))->get()->keyBy('id');

        $entries = [];
        foreach ($rows as $index => $row) {
            $userId = (int) $row->getAttribute('user_id');
            $entries[] = [
                'rank' => $index + 1,
                'user_id' => $userId,
                'name' => $names->get($userId)?->publicName() ?? 'Resident',
                'points' => (int) $row->getAttribute('total'),
                'is_me' => $userId === $viewer->id,
            ];
        }

        $myIndex = $totals->search(fn ($row) => (int) $row->getAttribute('user_id') === $viewer->id);

        return [
            'entries' => new LengthAwarePaginator($entries, $totals->count(), $perPage, $page),
            'me' => [
                'rank' => $myIndex === false ? null : $myIndex + 1,
                'points' => $myIndex === false ? 0 : (int) $totals[$myIndex]->getAttribute('total'),
            ],
        ];
    }

    /**
     * Barangays ranked by verified reports in the period.
     *
     * @return LengthAwarePaginator<int, array{rank: int, barangay_id: int, name: string, verified_reports: int, contributors: int}>
     */
    public function barangays(int $municipalityId, ?CarbonInterface $from, int $page = 1, int $perPage = 10): LengthAwarePaginator
    {
        $rows = EnvironmentalConcern::query()
            ->where('municipality_id', $municipalityId)
            ->whereNotNull('barangay_id')
            ->whereNotNull('verified_at')
            ->whereNotIn('status', [ConcernStatus::Rejected, ConcernStatus::Duplicate])
            ->when($from, fn ($query) => $query->where('verified_at', '>=', $from))
            ->selectRaw('barangay_id, COUNT(*) as verified_reports, COUNT(DISTINCT reporter_id) as contributors')
            ->groupBy('barangay_id')
            ->orderByDesc('verified_reports')
            ->orderByDesc('contributors')
            ->orderBy('barangay_id')
            ->get();

        $pageRows = $rows->forPage($page, $perPage);
        $names = Barangay::query()->whereIn('id', $pageRows->pluck('barangay_id'))->pluck('name', 'id');

        $ranked = [];
        foreach ($pageRows as $index => $row) {
            $barangayId = (int) $row->getAttribute('barangay_id');
            $ranked[] = [
                'rank' => $index + 1,
                'barangay_id' => $barangayId,
                'name' => (string) ($names[$barangayId] ?? 'Unknown'),
                'verified_reports' => (int) $row->getAttribute('verified_reports'),
                'contributors' => (int) $row->getAttribute('contributors'),
            ];
        }

        return new LengthAwarePaginator($ranked, $rows->count(), $perPage, $page);
    }
}
