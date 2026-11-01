<?php

namespace App\Http\Filters\V1;

use App\Enums\ConcernPriority;
use App\Enums\ConcernStatus;
use App\Models\EnvironmentalConcern;
use Closure;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Validation\Rule;

/**
 * Filters and sorting shared by report lists, maps, and exports. Every
 * input is validated against an allow-list before it reaches the query;
 * municipality_id is resolved by each controller against the viewer's
 * jurisdiction, so it has no filter method here.
 *
 * @extends QueryFilter<EnvironmentalConcern>
 */
class ConcernFilter extends QueryFilter
{
    /**
     * Named orders the SPA uses, written in ?sort syntax.
     *
     * @var array<string, string>
     */
    private const PRESETS = [
        'newest' => '-submittedAt',
        'oldest' => 'submittedAt',
        'reference' => 'reference',
        'updated' => '-updatedAt',
    ];

    protected array $sortable = [
        'submittedAt' => 'submitted_at',
        'updatedAt' => 'updated_at',
        'reference',
    ];

    protected string $defaultSort = self::PRESETS['newest'];

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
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
            'sort' => ['nullable', 'string', 'max:100', $this->sortRule()],
            'per_page' => ['nullable', 'integer', 'min:1', 'max:100'],
        ];
    }

    /**
     * ?status=submitted,verified (unknown values are ignored)
     */
    public function status(string $value): void
    {
        $statuses = array_values(array_intersect(
            array_map('trim', explode(',', $value)),
            ConcernStatus::values(),
        ));

        $this->builder->when($statuses !== [], fn (Builder $q) => $q->whereIn('status', $statuses));
    }

    public function categoryId(string $value): void
    {
        $this->builder->where('concern_category_id', (int) $value);
    }

    public function barangayId(string $value): void
    {
        $this->builder->where('barangay_id', (int) $value);
    }

    public function priority(string $value): void
    {
        $this->builder->where('priority', $value);
    }

    /**
     * ?from=2026-10-01 (inclusive, from the start of that day)
     */
    public function from(): void
    {
        $this->builder->where('submitted_at', '>=', $this->request->date('from')?->startOfDay());
    }

    /**
     * ?to=2026-10-31 (inclusive, to the end of that day)
     */
    public function to(): void
    {
        $this->builder->where('submitted_at', '<=', $this->request->date('to')?->endOfDay());
    }

    /**
     * ?attention=1 keeps reports that need MENRO attention.
     */
    public function attention(): void
    {
        $this->builder->when($this->request->boolean('attention'), fn (Builder $q) => $q->needsAttention());
    }

    /**
     * ?assigned_to=unassigned, or a staff member's id
     */
    public function assignedTo(string $value): void
    {
        if ($value === 'unassigned') {
            $this->builder->whereNull('assigned_to_id');
        } elseif (ctype_digit($value)) {
            $this->builder->where('assigned_to_id', (int) $value);
        }
    }

    /**
     * ?search= matches the reference, description, or location text.
     */
    public function search(): void
    {
        $term = '%'.addcslashes($this->request->string('search')->trim()->toString(), '%_\\').'%';

        $this->builder->where(fn (Builder $q) => $q
            ->where('reference', 'like', $term)
            ->orWhere('description', 'like', $term)
            ->orWhere('location_description', 'like', $term));
    }

    /**
     * ?sort=newest|oldest|reference|updated, or the general syntax
     * (?sort=-submittedAt,reference). Rows with equal values keep a stable
     * order by id, in the direction of the first column.
     */
    protected function sort(string $value): void
    {
        $attributes = $this->sortAttributes(self::PRESETS[$value] ?? $value);

        if ($attributes === []) {
            $attributes = $this->sortAttributes($this->defaultSort);
        }

        foreach ($attributes as [$column, $direction]) {
            $this->builder->orderBy($column, $direction);
        }

        $this->builder->orderBy('id', $attributes[0][1]);
    }

    protected function isValidSort(string $value): bool
    {
        return isset(self::PRESETS[$value]) || parent::isValidSort($value);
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
            'bbox' => ['nullable', 'string', 'max:100', 'regex:/^-?\d{1,3}(\.\d+)?(,-?\d{1,3}(\.\d+)?){3}$/', function (string $attribute, mixed $value, Closure $fail) {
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
}
