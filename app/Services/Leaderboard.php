<?php

namespace App\Services;

use App\Enums\ConcernStatus;
use App\Enums\GalleryAuthorType;
use App\Enums\GalleryPostKind;
use App\Enums\GalleryPostStatus;
use App\Enums\UserStatus;
use App\Models\Barangay;
use App\Models\EcoEventRegistration;
use App\Models\EcoPointTransaction;
use App\Models\EnvironmentalConcern;
use App\Models\GalleryPost;
use App\Models\User;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;
use Illuminate\Pagination\LengthAwarePaginator;

/**
 * Municipality leaderboards: residents from the ledger, barangays from
 * verified reports, approved clean-ups, and event check-ins.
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
            // Redeeming a reward or caring for a pet never costs a resident their rank.
            ->excludingSpending()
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
     * Barangays ranked by eco score in the period, one page at a time.
     *
     * @return LengthAwarePaginator<int, array{rank: int, barangay_id: int, name: string, score: int, verified_reports: int, clean_ups: int, event_check_ins: int, contributors: int}>
     */
    public function barangays(int $municipalityId, ?CarbonInterface $from, int $page = 1, int $perPage = 10): LengthAwarePaginator
    {
        $rows = $this->barangayScores($municipalityId, $from);

        return new LengthAwarePaginator(array_slice($rows, ($page - 1) * $perPage, $perPage), count($rows), $perPage, $page);
    }

    /**
     * Every barangay with activity in the period, ranked by eco score: one
     * point for each MENRO-verified report located in it, each clean-up
     * post MENRO approved there, and each eco event check-in by one of its
     * residents. Ties go to the barangay with more contributors.
     *
     * @return list<array{rank: int, barangay_id: int, name: string, score: int, verified_reports: int, clean_ups: int, event_check_ins: int, contributors: int}>
     */
    public function barangayScores(int $municipalityId, ?CarbonInterface $from): array
    {
        $sources = [
            'verified_reports' => EnvironmentalConcern::query()
                ->where('municipality_id', $municipalityId)
                ->whereNotNull('barangay_id')
                ->whereNotNull('verified_at')
                ->whereNotIn('status', [ConcernStatus::Rejected, ConcernStatus::Duplicate])
                ->when($from, fn ($query) => $query->where('verified_at', '>=', $from))
                ->selectRaw('barangay_id, reporter_id as person_id, COUNT(*) as total')
                ->groupBy('barangay_id', 'reporter_id'),
            'clean_ups' => GalleryPost::query()
                ->where('municipality_id', $municipalityId)
                ->whereNotNull('barangay_id')
                ->where('kind', GalleryPostKind::CleanUp)
                ->where('author_type', '!=', GalleryAuthorType::Menro)
                ->where('status', GalleryPostStatus::Approved)
                ->when($from, fn ($query) => $query->where('published_at', '>=', $from))
                ->selectRaw('barangay_id, user_id as person_id, COUNT(*) as total')
                ->groupBy('barangay_id', 'user_id'),
            'event_check_ins' => EcoEventRegistration::query()
                ->whereNotNull('barangay_id')
                ->whereNotNull('checked_in_at')
                ->whereHas('event', fn ($event) => $event->where('municipality_id', $municipalityId))
                ->when($from, fn ($query) => $query->where('checked_in_at', '>=', $from))
                ->selectRaw('barangay_id, user_id as person_id, COUNT(*) as total')
                ->groupBy('barangay_id', 'user_id'),
        ];

        $tally = [];

        foreach ($sources as $column => $query) {
            foreach ($query->toBase()->get() as $row) {
                $barangayId = (int) $row->barangay_id;
                $tally[$barangayId] ??= ['verified_reports' => 0, 'clean_ups' => 0, 'event_check_ins' => 0, 'people' => []];
                $tally[$barangayId][$column] += (int) $row->total;
                $tally[$barangayId]['people'][(int) $row->person_id] = true;
            }
        }

        $names = Barangay::query()->whereIn('id', array_keys($tally))->pluck('name', 'id');
        $rows = [];

        foreach ($tally as $barangayId => $counts) {
            $rows[] = [
                'barangay_id' => $barangayId,
                'name' => (string) ($names[$barangayId] ?? 'Unknown'),
                'score' => $counts['verified_reports'] + $counts['clean_ups'] + $counts['event_check_ins'],
                'verified_reports' => $counts['verified_reports'],
                'clean_ups' => $counts['clean_ups'],
                'event_check_ins' => $counts['event_check_ins'],
                'contributors' => count($counts['people']),
            ];
        }

        usort($rows, fn (array $a, array $b) => [$b['score'], $b['contributors'], $a['barangay_id']] <=> [$a['score'], $a['contributors'], $b['barangay_id']]);

        return array_values(array_map(
            fn (array $row, int $index) => ['rank' => $index + 1, ...$row],
            $rows,
            array_keys($rows),
        ));
    }
}
