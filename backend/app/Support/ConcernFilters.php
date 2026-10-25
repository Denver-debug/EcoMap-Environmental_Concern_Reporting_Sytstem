<?php

namespace App\Support;

use App\Enums\ConcernPriority;
use App\Enums\ConcernStatus;
use App\Models\EnvironmentalConcern;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/**
 * Server-side filtering and sorting shared by report lists, maps, and
 * exports. Every input is validated against an allow-list before it
 * reaches the query.
 */
final class ConcernFilters
{
    /**
     * @var array<string, array{0: string, 1: string}>
     */
    private const SORTS = [
        'newest' => ['submitted_at', 'desc'],
        'oldest' => ['submitted_at', 'asc'],
        'reference' => ['reference', 'asc'],
        'updated' => ['updated_at', 'desc'],
    ];

    /**
     * @return array<string, mixed>
     */
    public static function rules(): array
    {
        return [
            'status' => ['nullable', 'string', 'max:200'],
            'category_id' => ['nullable', 'integer'],
            'barangay_id' => ['nullable', 'integer'],
            'municipality_id' => ['nullable', 'integer'],
            'assigned_to' => ['nullable', 'string', 'max:20'],
            'priority' => ['nullable', Rule::enum(ConcernPriority::class)],
            'from' => ['nullable', 'date'],
            'to' => ['nullable', 'date', 'after_or_equal:from'],
            'search' => ['nullable', 'string', 'max:100'],
            'attention' => ['nullable', 'boolean'],
            'sort' => ['nullable', Rule::in(array_keys(self::SORTS))],
            'per_page' => ['nullable', 'integer', 'min:1', 'max:100'],
        ];
    }

    /**
     * @param  Builder<EnvironmentalConcern>  $query
     * @return Builder<EnvironmentalConcern>
     */
    public static function apply(Builder $query, Request $request): Builder
    {
        $statuses = self::statuses($request->string('status')->toString());

        $query
            ->when($statuses !== [], fn (Builder $q) => $q->whereIn('status', $statuses))
            ->when($request->filled('category_id'), fn (Builder $q) => $q->where('concern_category_id', $request->integer('category_id')))
            ->when($request->filled('barangay_id'), fn (Builder $q) => $q->where('barangay_id', $request->integer('barangay_id')))
            ->when($request->filled('priority'), fn (Builder $q) => $q->where('priority', $request->string('priority')->toString()))
            ->when($request->filled('from'), fn (Builder $q) => $q->where('submitted_at', '>=', $request->date('from')?->startOfDay()))
            ->when($request->filled('to'), fn (Builder $q) => $q->where('submitted_at', '<=', $request->date('to')?->endOfDay()))
            ->when($request->boolean('attention'), fn (Builder $q) => $q->needsAttention());

        if ($request->filled('assigned_to')) {
            $assignedTo = $request->string('assigned_to')->toString();

            if ($assignedTo === 'unassigned') {
                $query->whereNull('assigned_to_id');
            } elseif (ctype_digit($assignedTo)) {
                $query->where('assigned_to_id', (int) $assignedTo);
            }
        }

        if ($request->filled('search')) {
            $term = '%'.addcslashes($request->string('search')->trim()->toString(), '%_\\').'%';

            $query->where(fn (Builder $q) => $q
                ->where('reference', 'like', $term)
                ->orWhere('description', 'like', $term)
                ->orWhere('location_description', 'like', $term));
        }

        return $query;
    }

    /**
     * @param  Builder<EnvironmentalConcern>  $query
     * @return Builder<EnvironmentalConcern>
     */
    public static function sort(Builder $query, Request $request): Builder
    {
        [$column, $direction] = self::SORTS[$request->string('sort')->toString()] ?? self::SORTS['newest'];

        return $query->orderBy($column, $direction)->orderBy('id', $direction);
    }

    /**
     * Map viewport: "south,west,north,east" in degrees. Only map endpoints
     * accept it; lists and exports always cover the whole municipality.
     *
     * @return array<string, mixed>
     */
    public static function bboxRules(): array
    {
        return [
            'bbox' => ['nullable', 'string', 'max:100', 'regex:/^-?\d{1,3}(\.\d+)?(,-?\d{1,3}(\.\d+)?){3}$/', function (string $attribute, mixed $value, \Closure $fail) {
                if (is_string($value) && self::parseBbox($value) === null) {
                    $fail('The map area must be south,west,north,east with south below north and west of east.');
                }
            }],
        ];
    }

    /**
     * Limit a query to a map viewport.
     *
     * With $snapDecimals (public maps, whose coordinates are rounded to that
     * many decimals), the box first grows outward to whole rounding cells,
     * so whether a report is included depends only on its rounded position.
     * Shrinking the box therefore cannot reveal a more exact location.
     *
     * @param  Builder<EnvironmentalConcern>  $query
     * @return Builder<EnvironmentalConcern>
     */
    public static function bbox(Builder $query, ?string $bbox, ?int $snapDecimals = null): Builder
    {
        $box = $bbox === null ? null : self::parseBbox($bbox);

        if ($box === null) {
            return $query;
        }

        [$south, $west, $north, $east] = $box;

        if ($snapDecimals !== null) {
            // Edges on the half-cell lines where rounding changes value,
            // written exactly so the decimal columns compare cleanly.
            $cell = 10 ** -$snapDecimals;
            $edge = fn (float $cells, float $offset) => round(($cells + $offset) * $cell, $snapDecimals + 1);
            [$south, $west] = [$edge(floor(round($south / $cell, 6)), -0.5), $edge(floor(round($west / $cell, 6)), -0.5)];
            [$north, $east] = [$edge(ceil(round($north / $cell, 6)), 0.5), $edge(ceil(round($east / $cell, 6)), 0.5)];
        }

        return $query
            ->where('latitude', '>=', $south)->where('latitude', '<', $north)
            ->where('longitude', '>=', $west)->where('longitude', '<', $east);
    }

    /**
     * @return array{0: float, 1: float, 2: float, 3: float}|null
     */
    private static function parseBbox(string $value): ?array
    {
        $parts = array_map('floatval', explode(',', $value));

        if (count($parts) !== 4) {
            return null;
        }

        [$south, $west, $north, $east] = $parts;
        $valid = $south >= -90 && $north <= 90 && $west >= -180 && $east <= 180 && $south < $north && $west < $east;

        return $valid ? [$south, $west, $north, $east] : null;
    }

    public static function perPage(Request $request, int $default = 15): int
    {
        return min(100, max(1, $request->integer('per_page', $default)));
    }

    /**
     * @return list<string>
     */
    private static function statuses(string $value): array
    {
        if ($value === '') {
            return [];
        }

        return array_values(array_intersect(
            array_map('trim', explode(',', $value)),
            ConcernStatus::values(),
        ));
    }
}
