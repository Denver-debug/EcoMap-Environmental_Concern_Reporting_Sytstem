<?php

namespace App\Services;

use App\Enums\ConcernPriority;
use App\Enums\ConcernStatus;
use App\Models\EnvironmentalConcern;
use App\Models\Municipality;
use App\Support\GeoGrid;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\Cache;
use stdClass;

/**
 * The environmental risk grid: reports scored per ~250 m square cell, for
 * a choropleth map. A score shows where reported concerns concentrate and
 * stay open; it is not a measurement of pollution.
 *
 * Each report adds:
 *   report weight                       (1)
 *   + unresolved weight, unless resolved (1)
 *   + high-priority weight               (0.5, staff view only by default)
 * and fixed thresholds turn a cell's total into a level.
 */
class RiskGrid
{
    public const LEVELS = ['low', 'moderate', 'high', 'severe'];

    private const LABELS = ['low' => 'Low', 'moderate' => 'Moderate', 'high' => 'High', 'severe' => 'Severe'];

    public function __construct(private AnalyticsService $analytics, private GeoLocator $geo) {}

    /**
     * Square cells sized in metres at the municipality's latitude. Public
     * grids round coordinates the way public map pins are rounded first.
     */
    public function gridFor(Municipality $municipality, bool $public): GeoGrid
    {
        $latitude = $municipality->center_lat !== null
            ? (float) $municipality->center_lat
            : (float) app(SystemSettings::class)->get('map.default_center_lat');

        return GeoGrid::metres(
            max(50, (int) config('ecomap.map.risk.cell_size_m', 250)),
            $latitude,
            $public ? (int) config('ecomap.public_map_precision', 3) : null,
        );
    }

    /**
     * Scored cells for the reports in $scope, plus the empty cells inside
     * the municipality boundary ("baseline", drawn as low).
     *
     * @param  Builder<EnvironmentalConcern>  $scope
     * @return array{
     *     data: array{
     *         cell_size_m: int,
     *         lat_step: float,
     *         lng_step: float,
     *         levels: list<array{key: string, label: string, min: float}>,
     *         weights: array{report: float, unresolved: float, high_priority: float},
     *         cells: list<array{i: int, j: int, score: float, level: string, count: int, open: int, top_category: string|null, barangay: string|null}>,
     *         baseline: list<array{0: int, 1: int, 2: int}>,
     *     },
     *     meta: array{municipality_id: int, has_boundary: bool, baseline_skipped: bool, truncated: bool, contains_demo_data: bool},
     * }
     */
    public function build(Builder $scope, Municipality $municipality, bool $public): array
    {
        $grid = $this->gridFor($municipality, $public);
        $weights = $this->weights($public);
        $limit = max(1, (int) config('ecomap.map.risk.cell_limit', 5000));
        $resolved = ConcernStatus::Resolved->value;

        $rows = (clone $scope)->toBase()->reorder()
            ->selectRaw(
                $grid->selectSql().', COUNT(*) as aggregate'
                .', SUM(CASE WHEN status <> ? THEN 1 ELSE 0 END) as open_count'
                .sprintf(
                    ', SUM(%s + CASE WHEN status <> ? THEN %s ELSE 0 END + CASE WHEN priority = ? THEN %s ELSE 0 END) as score',
                    self::literal($weights['report']),
                    self::literal($weights['unresolved']),
                    self::literal($weights['high_priority']),
                ),
                [$resolved, $resolved, ConcernPriority::High->value],
            )
            ->groupBy('cell_lat', 'cell_lng')
            ->orderByDesc('score')
            ->orderBy('cell_lat')
            ->orderBy('cell_lng')
            ->limit($limit + 1)
            ->get();

        $truncated = $rows->count() > $limit;
        $rows = $rows->take($limit);

        $categories = $rows->isEmpty() ? collect() : $this->analytics->cellLeaderNames($scope, 'concern_category_id', $grid);
        $barangays = $rows->isEmpty() ? collect() : $this->analytics->cellLeaderNames($scope, 'barangay_id', $grid);

        $cells = $rows->map(function (stdClass $row) use ($grid, $categories, $barangays) {
            $score = round((float) $row->score, 1);

            return [
                'i' => (int) $row->cell_lat,
                'j' => (int) $row->cell_lng,
                'score' => $score,
                'level' => $this->level($score),
                'count' => (int) $row->aggregate,
                'open' => (int) $row->open_count,
                'top_category' => $categories->get($grid->key($row)),
                'barangay' => $barangays->get($grid->key($row)),
            ];
        });

        ['spans' => $baseline, 'skipped' => $baselineSkipped] = $this->baseline($municipality, $grid);

        return [
            'data' => [
                'cell_size_m' => max(50, (int) config('ecomap.map.risk.cell_size_m', 250)),
                'lat_step' => $grid->latStep,
                'lng_step' => $grid->lngStep,
                'levels' => $this->levels(),
                'weights' => $weights,
                'cells' => array_values($cells->all()),
                'baseline' => $baseline,
            ],
            'meta' => [
                'municipality_id' => $municipality->id,
                'has_boundary' => $municipality->hasBoundary(),
                'baseline_skipped' => $baselineSkipped,
                'truncated' => $truncated,
                'contains_demo_data' => (clone $scope)->where('is_demo', true)->exists(),
            ],
        ];
    }

    public function level(float $score): string
    {
        $thresholds = $this->thresholds();

        return match (true) {
            $score >= $thresholds['severe'] => 'severe',
            $score >= $thresholds['high'] => 'high',
            $score >= $thresholds['moderate'] => 'moderate',
            default => 'low',
        };
    }

    /**
     * Rows of empty in-boundary cells as [i, jStart, jEnd]: a cell is in
     * when its center is. Cached per boundary version and grid; saving a new
     * boundary changes the municipality's updated_at and so the key.
     *
     * @return array{spans: list<array{0: int, 1: int, 2: int}>, skipped: bool}
     */
    public function baseline(Municipality $municipality, GeoGrid $grid): array
    {
        if (! $municipality->hasBoundary()) {
            return ['spans' => [], 'skipped' => false];
        }

        $key = sprintf(
            'risk-grid:baseline:%d:%d:%.10F:%.10F',
            $municipality->id,
            $municipality->updated_at?->getTimestamp() ?? 0,
            $grid->latStep,
            $grid->lngStep,
        );

        return Cache::remember($key, now()->addDays((int) config('ecomap.map.risk.baseline_cache_days', 30)), function () use ($municipality, $grid) {
            // Loaded only on a cache miss: boundaries can be megabytes.
            $geojson = json_decode((string) Municipality::query()->whereKey($municipality->id)->value('boundary_geojson'), true);
            $bounds = is_array($geojson) ? $this->geo->bounds($geojson) : null;

            if ($bounds === null) {
                return ['spans' => [], 'skipped' => false];
            }

            [$south, , $north] = $bounds;
            $limit = (int) config('ecomap.map.risk.baseline_cell_limit', 20000);
            $spans = [];
            $total = 0;

            for ($i = (int) ceil($south / $grid->latStep); $i <= (int) floor($north / $grid->latStep); $i++) {
                foreach ($this->geo->scanline($geojson, $i * $grid->latStep) as [$west, $east]) {
                    $start = (int) ceil($west / $grid->lngStep);
                    $end = (int) floor($east / $grid->lngStep);

                    if ($start > $end) {
                        continue;
                    }

                    $total += $end - $start + 1;

                    if ($total > $limit) {
                        return ['spans' => [], 'skipped' => true];
                    }

                    $spans[] = [$i, $start, $end];
                }
            }

            return ['spans' => $spans, 'skipped' => false];
        });
    }

    /**
     * @return array{report: float, unresolved: float, high_priority: float}
     */
    private function weights(bool $public): array
    {
        $configured = (array) config('ecomap.map.risk.weights', []);
        $priorityPublished = (bool) config('ecomap.map.risk.include_priority_publicly', false);

        return [
            'report' => (float) ($configured['report'] ?? 1.0),
            'unresolved' => (float) ($configured['unresolved'] ?? 1.0),
            'high_priority' => $public && ! $priorityPublished ? 0.0 : (float) ($configured['high_priority'] ?? 0.5),
        ];
    }

    /**
     * @return array{moderate: float, high: float, severe: float}
     */
    private function thresholds(): array
    {
        $configured = (array) config('ecomap.map.risk.levels', []);

        return [
            'moderate' => (float) ($configured['moderate'] ?? 2.0),
            'high' => (float) ($configured['high'] ?? 5.0),
            'severe' => (float) ($configured['severe'] ?? 8.0),
        ];
    }

    /**
     * @return list<array{key: string, label: string, min: float}>
     */
    private function levels(): array
    {
        $minimums = ['low' => 0.0, ...$this->thresholds()];

        return array_map(fn (string $level) => [
            'key' => $level,
            'label' => self::LABELS[$level],
            'min' => $minimums[$level],
        ], self::LEVELS);
    }

    /**
     * Weights come from configuration, never the request; written as
     * literals so MySQL and SQLite add them the same way.
     */
    private static function literal(float $value): string
    {
        return sprintf('%.4F', $value);
    }
}
