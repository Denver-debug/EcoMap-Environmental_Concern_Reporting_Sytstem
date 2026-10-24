<?php

namespace App\Services;

use App\Enums\ChallengeStatus;
use App\Enums\ConcernStatus;
use App\Models\Barangay;
use App\Models\Challenge;
use App\Models\ChallengeProgressEvent;
use App\Models\ConcernCategory;
use App\Models\EcoPointTransaction;
use App\Models\EnvironmentalConcern;
use App\Models\Municipality;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;

/**
 * Database-derived statistics. Counting rules:
 *  - every report is counted once, under its current status
 *  - "pending verification" = Submitted + Under Verification
 *  - "ongoing" = Assigned + In Progress
 *  - Rejected and Duplicate are reported separately and never mixed in
 */
class AnalyticsService
{
    /**
     * @param  Builder<EnvironmentalConcern>  $scope
     * @return array<string, int>
     */
    public function statusCounts(Builder $scope): array
    {
        $counts = (clone $scope)
            ->toBase()
            ->reorder()
            ->selectRaw('status, COUNT(*) as aggregate')
            ->groupBy('status')
            ->pluck('aggregate', 'status');

        $value = fn (ConcernStatus $status) => (int) ($counts[$status->value] ?? 0);

        return [
            'total' => (int) $counts->sum(),
            'pending_verification' => $value(ConcernStatus::Submitted) + $value(ConcernStatus::UnderVerification),
            'submitted' => $value(ConcernStatus::Submitted),
            'under_verification' => $value(ConcernStatus::UnderVerification),
            'verified' => $value(ConcernStatus::Verified),
            'assigned' => $value(ConcernStatus::Assigned),
            'in_progress' => $value(ConcernStatus::InProgress),
            'resolved' => $value(ConcernStatus::Resolved),
            'rejected' => $value(ConcernStatus::Rejected),
            'duplicate' => $value(ConcernStatus::Duplicate),
        ];
    }

    /**
     * @param  Builder<EnvironmentalConcern>  $scope
     * @return list<array{value: string, label: string, group: string, count: int}>
     */
    public function byStatus(Builder $scope): array
    {
        $counts = $this->statusCounts($scope);

        return array_map(fn (ConcernStatus $status) => [
            'value' => $status->value,
            'label' => $status->label(),
            'group' => $status->group(),
            'count' => $counts[$status->value] ?? 0,
        ], ConcernStatus::cases());
    }

    /**
     * Every active category, including those with no reports.
     *
     * @param  Builder<EnvironmentalConcern>  $scope
     * @return list<array{id: int, name: string, count: int}>
     */
    public function byCategory(Builder $scope): array
    {
        $counts = (clone $scope)->toBase()->reorder()
            ->selectRaw('concern_category_id, COUNT(*) as aggregate')
            ->groupBy('concern_category_id')
            ->pluck('aggregate', 'concern_category_id');

        return array_values(ConcernCategory::query()->ordered()->get(['id', 'name', 'is_active'])
            ->filter(fn (ConcernCategory $category) => $category->is_active || isset($counts[$category->id]))
            ->map(fn (ConcernCategory $category) => [
                'id' => $category->id,
                'name' => $category->name,
                'count' => (int) ($counts[$category->id] ?? 0),
            ])->all());
    }

    /**
     * @param  Builder<EnvironmentalConcern>  $scope
     * @return list<array{id: int|null, name: string, count: int, resolved: int}>
     */
    public function byBarangay(Builder $scope, int $municipalityId): array
    {
        $rows = (clone $scope)->toBase()->reorder()
            ->selectRaw('barangay_id, COUNT(*) as aggregate, SUM(CASE WHEN status = ? THEN 1 ELSE 0 END) as resolved', [ConcernStatus::Resolved->value])
            ->groupBy('barangay_id')
            ->get()
            ->keyBy(fn (object $row) => (int) $row->barangay_id);

        $result = Barangay::query()->where('municipality_id', $municipalityId)->orderBy('name')->get(['id', 'name'])
            ->map(fn (Barangay $barangay) => [
                'id' => $barangay->id,
                'name' => $barangay->name,
                'count' => (int) ($rows->get($barangay->id)->aggregate ?? 0),
                'resolved' => (int) ($rows->get($barangay->id)->resolved ?? 0),
            ])
            ->sortByDesc('count')
            ->values()
            ->all();

        if ($rows->has(0)) {
            $result[] = ['id' => null, 'name' => 'Barangay not specified', 'count' => (int) $rows->get(0)->aggregate, 'resolved' => (int) $rows->get(0)->resolved];
        }

        return array_values($result);
    }

    /**
     * Submitted, verified, and resolved counts per month.
     *
     * @param  Builder<EnvironmentalConcern>  $scope
     * @return list<array{month: string, label: string, submitted: int, verified: int, resolved: int}>
     */
    public function monthlyTrend(Builder $scope, CarbonInterface $from, CarbonInterface $to, string $timezone): array
    {
        $months = [];
        $cursor = CarbonImmutable::parse($from)->setTimezone($timezone)->startOfMonth();
        $end = CarbonImmutable::parse($to)->setTimezone($timezone)->startOfMonth();

        while ($cursor->lte($end) && count($months) < 36) {
            $months[$cursor->format('Y-m')] = ['month' => $cursor->format('Y-m'), 'label' => $cursor->format('M Y'), 'submitted' => 0, 'verified' => 0, 'resolved' => 0];
            $cursor = $cursor->addMonth();
        }

        $rows = (clone $scope)->toBase()->reorder()
            ->where(fn ($query) => $query
                ->whereBetween('submitted_at', [$from, $to])
                ->orWhereBetween('verified_at', [$from, $to])
                ->orWhereBetween('resolved_at', [$from, $to]))
            ->get(['submitted_at', 'verified_at', 'resolved_at']);

        foreach ($rows as $row) {
            foreach (['submitted_at' => 'submitted', 'verified_at' => 'verified', 'resolved_at' => 'resolved'] as $column => $key) {
                if ($row->{$column} === null) {
                    continue;
                }

                $moment = CarbonImmutable::parse((string) $row->{$column}, 'UTC');

                if ($moment->lt($from) || $moment->gt($to)) {
                    continue;
                }

                $month = $moment->setTimezone($timezone)->format('Y-m');

                if (isset($months[$month])) {
                    $months[$month][$key]++;
                }
            }
        }

        return array_values($months);
    }

    /**
     * Median and average hours from submission to verification and to
     * resolution, for reports in scope.
     *
     * @param  Builder<EnvironmentalConcern>  $scope
     * @return array{verification: array{median_hours: float|null, average_hours: float|null, count: int}, resolution: array{median_hours: float|null, average_hours: float|null, count: int}}
     */
    public function responseTimes(Builder $scope): array
    {
        $rows = (clone $scope)->toBase()->reorder()
            ->whereNotNull('verified_at')
            ->get(['submitted_at', 'verified_at', 'resolved_at']);

        $hours = fn (string $from, string $to): float => max(0.0, CarbonImmutable::parse($from)->diffInMinutes(CarbonImmutable::parse($to)) / 60);

        $verification = $rows->map(fn (object $row) => $hours((string) $row->submitted_at, (string) $row->verified_at));
        $resolution = $rows->filter(fn (object $row) => $row->resolved_at !== null)
            ->map(fn (object $row) => $hours((string) $row->submitted_at, (string) $row->resolved_at));

        return [
            'verification' => $this->summarize($verification),
            'resolution' => $this->summarize($resolution),
        ];
    }

    /**
     * Frequently reported locations, grouped on a ~500 m grid. Grouping shows
     * where reports concentrate; it does not establish a cause.
     *
     * @param  Builder<EnvironmentalConcern>  $scope
     * @return list<array{lat: float, lng: float, count: int, barangay: string|null, top_category: string|null}>
     */
    public function hotspots(Builder $scope, int $limit = 8): array
    {
        $rows = (clone $scope)->reorder()
            ->with(['barangay:id,name', 'category:id,name'])
            ->get(['id', 'latitude', 'longitude', 'barangay_id', 'concern_category_id']);

        /** @var array<string, array{lat_sum: float, lng_sum: float, count: int, barangays: array<string, int>, categories: array<string, int>}> $cells */
        $cells = [];

        foreach ($rows as $concern) {
            $lat = (float) $concern->latitude;
            $lng = (float) $concern->longitude;
            $key = sprintf('%.3f:%.3f', round($lat / 0.005) * 0.005, round($lng / 0.005) * 0.005);

            $cells[$key] ??= ['lat_sum' => 0.0, 'lng_sum' => 0.0, 'count' => 0, 'barangays' => [], 'categories' => []];
            $cells[$key]['lat_sum'] += $lat;
            $cells[$key]['lng_sum'] += $lng;
            $cells[$key]['count']++;

            if ($concern->barangay !== null) {
                $cells[$key]['barangays'][$concern->barangay->name] = ($cells[$key]['barangays'][$concern->barangay->name] ?? 0) + 1;
            }

            $cells[$key]['categories'][$concern->category->name] = ($cells[$key]['categories'][$concern->category->name] ?? 0) + 1;
        }

        $hotspots = [];

        foreach ($cells as $cell) {
            if ($cell['count'] < 2) {
                continue;
            }

            arsort($cell['barangays']);
            arsort($cell['categories']);

            $hotspots[] = [
                'lat' => round($cell['lat_sum'] / $cell['count'], 4),
                'lng' => round($cell['lng_sum'] / $cell['count'], 4),
                'count' => $cell['count'],
                'barangay' => array_key_first($cell['barangays']),
                'top_category' => array_key_first($cell['categories']),
            ];
        }

        usort($hotspots, fn (array $a, array $b) => $b['count'] <=> $a['count']);

        return array_slice($hotspots, 0, $limit);
    }

    /**
     * @return array{active_challenges: int, participants: int, verified_contributions: int, points_issued: int}
     */
    public function participation(int $municipalityId, CarbonInterface $from, CarbonInterface $to): array
    {
        $challengeIds = Challenge::query()
            ->where(fn ($query) => $query->where('municipality_id', $municipalityId)->orWhere('scope', 'platform'))
            ->pluck('id');

        return [
            'active_challenges' => Challenge::query()->whereIn('id', $challengeIds)->where('status', ChallengeStatus::Active)->count(),
            'participants' => ChallengeProgressEvent::query()
                ->whereIn('challenge_id', $challengeIds)
                ->whereBetween('occurred_at', [$from, $to])
                ->whereHas('concern', fn ($concern) => $concern->where('municipality_id', $municipalityId))
                ->distinct()
                ->count('user_id'),
            'verified_contributions' => ChallengeProgressEvent::query()
                ->whereIn('challenge_id', $challengeIds)
                ->whereBetween('occurred_at', [$from, $to])
                ->whereHas('concern', fn ($concern) => $concern->where('municipality_id', $municipalityId))
                ->count(),
            'points_issued' => (int) EcoPointTransaction::query()
                ->where('municipality_id', $municipalityId)
                ->whereBetween('created_at', [$from, $to])
                ->where('points', '>', 0)
                ->sum('points'),
        ];
    }

    /**
     * Aggregate comparison of municipalities. No personal data.
     *
     * @param  list<int>|null  $municipalityIds  null = every municipality
     * @return list<array<string, mixed>>
     */
    public function municipalityComparison(?array $municipalityIds, CarbonInterface $from, CarbonInterface $to): array
    {
        $municipalities = Municipality::query()
            ->with(['district:id,name', 'office:id,municipality_id,name'])
            ->when($municipalityIds !== null, fn ($query) => $query->whereIn('id', $municipalityIds ?? []))
            ->orderByDesc('is_active')
            ->orderBy('name')
            ->get();

        return array_values($municipalities->map(function (Municipality $municipality) use ($from, $to) {
            $scope = EnvironmentalConcern::query()
                ->where('municipality_id', $municipality->id)
                ->whereBetween('submitted_at', [$from, $to]);
            $counts = $this->statusCounts($scope);
            $times = $this->responseTimes($scope);
            $accepted = $counts['total'] - $counts['rejected'] - $counts['duplicate'];

            return [
                'id' => $municipality->id,
                'name' => $municipality->name,
                'district' => $municipality->district?->name,
                'office' => $municipality->office?->name,
                'is_active' => $municipality->is_active,
                'is_demo' => $municipality->is_demo,
                'onboarded' => $municipality->onboarded_at !== null,
                'total' => $counts['total'],
                'pending_verification' => $counts['pending_verification'],
                'ongoing' => $counts['verified'] + $counts['assigned'] + $counts['in_progress'],
                'resolved' => $counts['resolved'],
                'not_accepted' => $counts['rejected'] + $counts['duplicate'],
                'resolution_rate' => $accepted > 0 ? round($counts['resolved'] / $accepted * 100, 1) : null,
                'median_resolution_hours' => $times['resolution']['median_hours'],
                'participants' => EcoPointTransaction::query()
                    ->where('municipality_id', $municipality->id)
                    ->whereBetween('created_at', [$from, $to])
                    ->distinct()
                    ->count('user_id'),
                'active_challenges' => Challenge::query()->where('municipality_id', $municipality->id)->where('status', ChallengeStatus::Active)->count(),
            ];
        })->all());
    }

    /**
     * Whether demonstration records are part of the scope.
     *
     * @param  Builder<EnvironmentalConcern>  $scope
     */
    public function containsDemoData(Builder $scope): bool
    {
        return (clone $scope)->reorder()->where('is_demo', true)->exists();
    }

    /**
     * @param  Collection<int, float>  $values
     * @return array{median_hours: float|null, average_hours: float|null, count: int}
     */
    private function summarize(Collection $values): array
    {
        if ($values->isEmpty()) {
            return ['median_hours' => null, 'average_hours' => null, 'count' => 0];
        }

        return [
            'median_hours' => round((float) $values->median(), 1),
            'average_hours' => round((float) $values->avg(), 1),
            'count' => $values->count(),
        ];
    }
}
