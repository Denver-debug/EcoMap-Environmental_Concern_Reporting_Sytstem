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
