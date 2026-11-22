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
use App\Models\User;
use App\Support\GeoGrid;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use stdClass;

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
     * Hotspots group reports on a ~500 m grid.
     */
    private const HOTSPOT_STEP_DEGREES = 0.005;

    /**
     * @param  Builder<EnvironmentalConcern>  $scope
     * @return array<string, int>
     */
    public function statusCounts(Builder $scope): array
    {
        return $this->summarizeStatuses((clone $scope)
            ->toBase()
            ->reorder()
            ->selectRaw('status, COUNT(*) as aggregate')
            ->groupBy('status')
            ->pluck('aggregate', 'status'));
    }

    /**
     * @param  Collection<array-key, mixed>  $counts  report count keyed by status value
     * @return array<string, int>
     */
    private function summarizeStatuses(Collection $counts): array
    {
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
     * @param  array<string, int>|null  $counts  statusCounts() of the same scope, when already loaded
     * @return list<array{value: string, label: string, group: string, count: int}>
     */
    public function byStatus(Builder $scope, ?array $counts = null): array
    {
        $counts ??= $this->statusCounts($scope);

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

        $verification = $rows->map(fn (object $row) => $this->hoursBetween((string) $row->submitted_at, (string) $row->verified_at));
        $resolution = $rows->filter(fn (object $row) => $row->resolved_at !== null)
            ->map(fn (object $row) => $this->hoursBetween((string) $row->submitted_at, (string) $row->resolved_at));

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
        $grid = GeoGrid::degrees(self::HOTSPOT_STEP_DEGREES);

        // Grid cells are computed and counted in the database, so the cost does
        // not grow with the number of reports loaded into PHP. Ties go to the
        // earliest report.
        $cells = (clone $scope)->toBase()->reorder()
            ->selectRaw($grid->selectSql().', COUNT(*) as aggregate, AVG(latitude) as lat, AVG(longitude) as lng, MIN(id) as first_id')
            ->groupBy('cell_lat', 'cell_lng')
            ->havingRaw('COUNT(*) >= 2')
            ->orderByDesc('aggregate')
            ->orderBy('first_id')
            ->limit($limit)
            ->get();

        if ($cells->isEmpty()) {
            return [];
        }

        $barangays = $this->cellLeaderNames($scope, 'barangay_id', $grid);
        $categories = $this->cellLeaderNames($scope, 'concern_category_id', $grid);

        return array_values($cells->map(fn (stdClass $row) => [
            'lat' => round((float) $row->lat, 4),
            'lng' => round((float) $row->lng, 4),
            'count' => (int) $row->aggregate,
            'barangay' => $barangays->get($grid->key($row)),
            'top_category' => $categories->get($grid->key($row)),
        ])->all());
    }

    /**
     * The name of the most reported barangay or category in each grid cell,
     * keyed by cell ("i:j"). Ties go to the earliest report.
     *
     * @param  Builder<EnvironmentalConcern>  $scope
     * @param  'barangay_id'|'concern_category_id'  $column
     * @return Collection<string, string>
     */
    public function cellLeaderNames(Builder $scope, string $column, GeoGrid $grid): Collection
    {
        $leaders = (clone $scope)->toBase()->reorder()
            ->whereNotNull($column)
            ->selectRaw($grid->selectSql().", {$column} as leader_id, COUNT(*) as aggregate, MIN(id) as first_id")
            ->groupBy('cell_lat', 'cell_lng', $column)
            ->orderByDesc('aggregate')
            ->orderBy('first_id')
            ->get()
            ->unique(fn (stdClass $row) => $grid->key($row))
            ->mapWithKeys(fn (stdClass $row) => [$grid->key($row) => (int) $row->leader_id]);

        $names = ($column === 'barangay_id' ? Barangay::query() : ConcernCategory::query())
            ->whereIn('id', $leaders->values())
            ->pluck('name', 'id');

        return $leaders->map(fn (int $id) => $names->get($id))->filter()->map(fn ($name) => (string) $name);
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
            ->withoutBoundary()
            ->with(['district:id,name', 'office:id,municipality_id,name'])
            ->when($municipalityIds !== null, fn ($query) => $query->whereIn('id', $municipalityIds ?? []))
            ->orderByDesc('is_active')
            ->orderBy('name')
            ->get();

        if ($municipalities->isEmpty()) {
            return [];
        }

        // One grouped query per metric for every municipality, rather than a
        // set of queries per municipality.
        $ids = $municipalities->modelKeys();
        $reports = EnvironmentalConcern::query()->toBase()
            ->whereIn('municipality_id', $ids)
            ->whereBetween('submitted_at', [$from, $to]);

        $statusRows = (clone $reports)
            ->selectRaw('municipality_id, status, COUNT(*) as aggregate')
            ->groupBy('municipality_id', 'status')
            ->get()
            ->groupBy('municipality_id');

        // Same population as responseTimes(): verified reports that were resolved.
        $resolutionHours = (clone $reports)
            ->whereNotNull('verified_at')
            ->whereNotNull('resolved_at')
            ->get(['municipality_id', 'submitted_at', 'resolved_at'])
            ->groupBy('municipality_id')
            ->map(fn (Collection $rows) => $this->summarize(
                $rows->map(fn (object $row) => $this->hoursBetween((string) $row->submitted_at, (string) $row->resolved_at)),
            )['median_hours']);

        $participants = EcoPointTransaction::query()->toBase()
            ->whereIn('municipality_id', $ids)
            ->whereBetween('created_at', [$from, $to])
            ->selectRaw('municipality_id, COUNT(DISTINCT user_id) as aggregate')
            ->groupBy('municipality_id')
            ->pluck('aggregate', 'municipality_id');

        $activeChallenges = Challenge::query()
            ->whereIn('municipality_id', $ids)
            ->where('status', ChallengeStatus::Active)
            ->toBase()
            ->selectRaw('municipality_id, COUNT(*) as aggregate')
            ->groupBy('municipality_id')
            ->pluck('aggregate', 'municipality_id');

        return array_values($municipalities->map(function (Municipality $municipality) use ($statusRows, $resolutionHours, $participants, $activeChallenges) {
            $counts = $this->summarizeStatuses(collect($statusRows->get($municipality->id, []))->pluck('aggregate', 'status'));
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
                'median_resolution_hours' => $resolutionHours->get($municipality->id),
                'participants' => (int) ($participants[$municipality->id] ?? 0),
                'active_challenges' => (int) ($activeChallenges[$municipality->id] ?? 0),
            ];
        })->all());
    }

    /**
     * Reports submitted and resolved so far this month against the same
     * number of days of the previous month, so a partial month is compared
     * fairly.
     *
     * @param  Builder<EnvironmentalConcern>  $scope
     * @return array{submitted: array{current: int, previous: int}, resolved: array{current: int, previous: int}}
     */
    public function monthToDate(Builder $scope, string $timezone): array
    {
        $now = CarbonImmutable::now($timezone);
        $currentStart = $now->startOfMonth();
        $previousStart = $currentStart->subMonth();
        // Clamp to the previous month's length (31 March compares with 28/29 February).
        $previousEnd = $previousStart->addSeconds($now->diffInSeconds($currentStart, true))->min($currentStart);

        $count = fn (string $column, CarbonInterface $from, CarbonInterface $to) => (clone $scope)->toBase()->reorder()
            ->whereBetween($column, [$from->utc(), $to->utc()])
            ->count();

        return [
            'submitted' => ['current' => $count('submitted_at', $currentStart, $now), 'previous' => $count('submitted_at', $previousStart, $previousEnd)],
            'resolved' => ['current' => $count('resolved_at', $currentStart, $now), 'previous' => $count('resolved_at', $previousStart, $previousEnd)],
        ];
    }

    /**
     * Open reports (pending verification or ongoing) grouped by how long ago
     * they were submitted.
     *
     * @param  Builder<EnvironmentalConcern>  $scope
     * @return list<array{key: string, label: string, count: int}>
     */
    public function openAging(Builder $scope): array
    {
        $now = CarbonImmutable::now();
        $buckets = [
            ['key' => 'under_2_days', 'label' => 'Under 2 days', 'since' => $now->subDays(2)],
            ['key' => '2_7_days', 'label' => '2–7 days', 'since' => $now->subDays(7)],
            ['key' => '1_2_weeks', 'label' => '1–2 weeks', 'since' => $now->subDays(14)],
            ['key' => '2_4_weeks', 'label' => '2–4 weeks', 'since' => $now->subDays(30)],
            ['key' => '1_3_months', 'label' => '1–3 months', 'since' => $now->subDays(90)],
            ['key' => 'over_3_months', 'label' => 'Over 3 months', 'since' => null],
        ];

        $cases = [];
        $bindings = [];

        foreach ($buckets as $bucket) {
            if ($bucket['since'] === null) {
                $cases[] = 'ELSE ?';
                $bindings[] = $bucket['key'];

                continue;
            }

            $cases[] = 'WHEN submitted_at >= ? THEN ?';
            array_push($bindings, $bucket['since'], $bucket['key']);
        }

        $counts = (clone $scope)->toBase()->reorder()
            ->whereIn('status', array_map(fn (ConcernStatus $status) => $status->value, [...ConcernStatus::pendingVerification(), ConcernStatus::Verified, ConcernStatus::Assigned, ConcernStatus::InProgress]))
            ->selectRaw('CASE '.implode(' ', $cases).' END as bucket, COUNT(*) as aggregate', $bindings)
            ->groupBy('bucket')
            ->pluck('aggregate', 'bucket');

        return array_map(fn (array $bucket) => [
            'key' => $bucket['key'],
            'label' => $bucket['label'],
            'count' => (int) ($counts[$bucket['key']] ?? 0),
        ], $buckets);
    }

    /**
     * Median hours to verify (by month verified) and to resolve (by month
     * resolved). Months with no completed reports are null, not zero.
     *
     * @param  Builder<EnvironmentalConcern>  $scope
     * @return list<array{month: string, label: string, verification: float|null, resolution: float|null}>
     */
    public function responseTimeTrend(Builder $scope, CarbonInterface $from, CarbonInterface $to, string $timezone): array
    {
        $months = [];
        $cursor = CarbonImmutable::parse($from)->setTimezone($timezone)->startOfMonth();
        $end = CarbonImmutable::parse($to)->setTimezone($timezone)->startOfMonth();

        while ($cursor->lte($end) && count($months) < 36) {
            $months[$cursor->format('Y-m')] = ['verification' => collect(), 'resolution' => collect(), 'label' => $cursor->format('M Y')];
            $cursor = $cursor->addMonth();
        }

        $rows = (clone $scope)->toBase()->reorder()
            ->whereNotNull('verified_at')
            ->where(fn ($query) => $query->whereBetween('verified_at', [$from, $to])->orWhereBetween('resolved_at', [$from, $to]))
            ->get(['submitted_at', 'verified_at', 'resolved_at']);

        foreach ($rows as $row) {
            foreach (['verified_at' => 'verification', 'resolved_at' => 'resolution'] as $column => $key) {
                if ($row->{$column} === null) {
                    continue;
                }

                $moment = CarbonImmutable::parse((string) $row->{$column}, 'UTC');
                $month = $moment->setTimezone($timezone)->format('Y-m');

                if ($moment->betweenIncluded($from, $to) && isset($months[$month])) {
                    $months[$month][$key]->push($this->hoursBetween((string) $row->submitted_at, (string) $row->{$column}));
                }
            }
        }

        return array_values(array_map(fn (string $month, array $values) => [
            'month' => $month,
            'label' => $values['label'],
            'verification' => $this->summarize($values['verification'])['median_hours'],
            'resolution' => $this->summarize($values['resolution'])['median_hours'],
        ], array_keys($months), $months));
    }

    /**
     * Share of reports verified within the attention target, among reports
     * verified in the period.
     *
     * @param  Builder<EnvironmentalConcern>  $scope
     * @return array{target_hours: int, on_time: int, count: int, share: float|null}
     */
    public function verificationCompliance(Builder $scope, CarbonInterface $from, CarbonInterface $to): array
    {
        $target = (int) config('ecomap.attention.verification_hours', 48);
        $hours = (clone $scope)->toBase()->reorder()
            ->whereBetween('verified_at', [$from, $to])
            ->get(['submitted_at', 'verified_at'])
            ->map(fn (object $row) => $this->hoursBetween((string) $row->submitted_at, (string) $row->verified_at));
        $onTime = $hours->filter(fn (float $value) => $value <= $target)->count();

        return [
            'target_hours' => $target,
            'on_time' => $onTime,
            'count' => $hours->count(),
            'share' => $hours->isEmpty() ? null : round($onTime / $hours->count() * 100, 1),
        ];
    }

    /**
     * Reports per category in the last $days days against the $days before,
     * ordered by the largest increase. Categories with no reports in either
     * window are left out.
     *
     * @param  Builder<EnvironmentalConcern>  $scope
     * @return list<array{id: int, name: string, current: int, previous: int, change: int}>
     */
    public function categoryShift(Builder $scope, int $days = 30): array
    {
        $now = CarbonImmutable::now();
        $counts = fn (CarbonInterface $from, CarbonInterface $to) => (clone $scope)->toBase()->reorder()
            ->whereBetween('submitted_at', [$from, $to])
            ->selectRaw('concern_category_id, COUNT(*) as aggregate')
            ->groupBy('concern_category_id')
            ->pluck('aggregate', 'concern_category_id');

        $current = $counts($now->subDays($days), $now);
        $previous = $counts($now->subDays($days * 2), $now->subDays($days));
        $ids = $current->keys()->merge($previous->keys())->unique();

        return ConcernCategory::query()->whereIn('id', $ids)->get(['id', 'name'])
            ->map(fn (ConcernCategory $category) => [
                'id' => $category->id,
                'name' => $category->name,
                'current' => (int) ($current[$category->id] ?? 0),
                'previous' => (int) ($previous[$category->id] ?? 0),
                'change' => (int) ($current[$category->id] ?? 0) - (int) ($previous[$category->id] ?? 0),
            ])
            ->sortBy([['change', 'desc'], ['current', 'desc'], ['name', 'asc']])
            ->values()
            ->all();
    }

    /**
     * Ongoing reports (Assigned + In Progress) per person, including people
     * with none, and how many of them are past their target date.
     *
     * @param  Builder<EnvironmentalConcern>  $scope
     * @param  Collection<int, User>  $personnel
     * @return list<array{id: int, name: string, open: int, overdue: int}>
     */
    public function workload(Builder $scope, Collection $personnel): array
    {
        $working = (clone $scope)->reorder()
            ->whereIn('status', [ConcernStatus::Assigned->value, ConcernStatus::InProgress->value])
            ->whereNotNull('assigned_to_id');

        $open = (clone $working)->toBase()
            ->selectRaw('assigned_to_id, COUNT(*) as aggregate')
            ->groupBy('assigned_to_id')
            ->pluck('aggregate', 'assigned_to_id');
        $overdue = (clone $working)
            ->whereHas('currentAssignment', fn (Builder $assignment) => $assignment->whereDate('target_date', '<', now()->toDateString()))
            ->toBase()
            ->selectRaw('assigned_to_id, COUNT(*) as aggregate')
            ->groupBy('assigned_to_id')
            ->pluck('aggregate', 'assigned_to_id');

        // Reports can stay with someone who has since left the office.
        $people = $personnel->keyBy('id');
        $missing = $open->keys()->diff($people->keys());

        if ($missing->isNotEmpty()) {
            $people = $people->union(User::query()->whereIn('id', $missing)->get(['id', 'name'])->keyBy('id'));
        }

        return $people->map(fn (User $person) => [
            'id' => $person->id,
            'name' => $person->name,
            'open' => (int) ($open[$person->id] ?? 0),
            'overdue' => (int) ($overdue[$person->id] ?? 0),
        ])
            ->sortBy([['open', 'desc'], ['name', 'asc']])
            ->values()
            ->all();
    }

    /**
     * Rows created per month, for any table with a created_at column.
     *
     * @param  Builder<covariant \Illuminate\Database\Eloquent\Model>  $query
     * @return list<array{month: string, label: string, count: int}>
     */
    public function monthlyCreated(Builder $query, CarbonInterface $from, CarbonInterface $to, string $timezone): array
    {
        $months = [];
        $cursor = CarbonImmutable::parse($from)->setTimezone($timezone)->startOfMonth();
        $end = CarbonImmutable::parse($to)->setTimezone($timezone)->startOfMonth();

        while ($cursor->lte($end) && count($months) < 36) {
            $months[$cursor->format('Y-m')] = ['month' => $cursor->format('Y-m'), 'label' => $cursor->format('M Y'), 'count' => 0];
            $cursor = $cursor->addMonth();
        }

        foreach ((clone $query)->toBase()->reorder()->whereBetween('created_at', [$from, $to])->pluck('created_at') as $created) {
            $month = CarbonImmutable::parse((string) $created, 'UTC')->setTimezone($timezone)->format('Y-m');

            if (isset($months[$month])) {
                $months[$month]['count']++;
            }
        }

        return array_values($months);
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
     * Elapsed hours between two stored timestamps, never negative. Stored
     * timestamps have whole seconds, so Unix timestamps are exact.
     */
    private function hoursBetween(string $from, string $to): float
    {
        return max(0.0, ((int) strtotime($to) - (int) strtotime($from)) / 3600);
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
