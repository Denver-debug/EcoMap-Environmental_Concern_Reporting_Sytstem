<?php

namespace App\Http\Filters\V1;

use Closure;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use ReflectionClass;
use ReflectionMethod;

/**
 * Turns query-string parameters into query conditions. Each filled
 * parameter calls the child filter method of the same name in camelCase
 * (?category_id=4 calls categoryId('4')); parameters without a method
 * are ignored. Only public filter methods declared on the child class can
 * be reached, so clients cannot call apply(), sort(), or anything else.
 *
 * @template TModel of \Illuminate\Database\Eloquent\Model
 */
abstract class QueryFilter
{
    /** @var Builder<TModel> */
    protected Builder $builder;

    protected bool $sorting = true;

    /**
     * Names ?sort may use. A string key maps a public name to its column
     * ('createdAt' => 'created_at'); a plain value is both name and column.
     *
     * @var array<int|string, string>
     */
    protected array $sortable = [];

    /**
     * Order used when ?sort is absent, in the same syntax as ?sort.
     */
    protected string $defaultSort = '';

    /** @var array<class-string, array<string, true>> */
    private static array $filterMethods = [];

    public function __construct(protected Request $request) {}

    /**
     * Validation rules for the parameters this filter accepts.
     *
     * @return array<string, mixed>
     */
    abstract public function rules(): array;

    /**
     * @param  Builder<TModel>  $builder
     * @return Builder<TModel>
     */
    public function apply(Builder $builder): Builder
    {
        $this->builder = $builder;

        foreach (array_keys($this->request->all()) as $key) {
            $method = Str::camel((string) $key);

            if (isset($this->filterMethods()[$method]) && $this->request->filled((string) $key)) {
                $this->{$method}($this->request->input((string) $key));
            }
        }

        if ($this->sorting) {
            $this->sort($this->request->string('sort')->trim()->toString());
        }

        return $builder;
    }

    /**
     * The same filters without ordering, for queries that set their own
     * order (map markers, exports).
     */
    public function withoutSorting(): static
    {
        $filter = clone $this;
        $filter->sorting = false;

        return $filter;
    }

    /**
     * Rows per page from ?per_page, kept between 1 and 100.
     */
    public function perPage(int $default = 15): int
    {
        return min(100, max(1, $this->request->integer('per_page', $default)));
    }

    /**
     * Validation for ?sort: every name must be on the $sortable list.
     */
    public function sortRule(): Closure
    {
        return function (string $attribute, mixed $value, Closure $fail): void {
            if (! is_string($value) || ! $this->isValidSort($value)) {
                $fail('validation.in')->translate();
            }
        };
    }

    /**
     * ?sort=name              ascending
     * ?sort=-createdAt        descending (leading minus)
     * ?sort=status,name       several columns, in order
     */
    protected function sort(string $value): void
    {
        foreach ($this->sortAttributes($value !== '' ? $value : $this->defaultSort) as [$column, $direction]) {
            $this->builder->orderBy($column, $direction);
        }
    }

    protected function isValidSort(string $value): bool
    {
        foreach (explode(',', $value) as $name) {
            if ($this->sortColumn($this->sortName($name)) === null) {
                return false;
            }
        }

        return true;
    }

    /**
     * Columns and directions for a ?sort value. Names that are not on the
     * $sortable list are skipped, so client text never reaches orderBy().
     *
     * @return list<array{0: string, 1: 'asc'|'desc'}>
     */
    protected function sortAttributes(string $value): array
    {
        $attributes = [];

        foreach (array_filter(explode(',', $value), fn (string $name) => trim($name) !== '') as $name) {
            $column = $this->sortColumn($this->sortName($name));

            if ($column !== null) {
                $attributes[] = [$column, str_starts_with(trim($name), '-') ? 'desc' : 'asc'];
            }
        }

        return $attributes;
    }

    private function sortName(string $name): string
    {
        $name = trim($name);

        return str_starts_with($name, '-') ? substr($name, 1) : $name;
    }

    private function sortColumn(string $name): ?string
    {
        foreach ($this->sortable as $key => $column) {
            if ($key === $name || (is_int($key) && $column === $name)) {
                return $column;
            }
        }

        return null;
    }

    /**
     * @return array<string, true>
     */
    private function filterMethods(): array
    {
        return self::$filterMethods[static::class] ??= array_fill_keys(
            collect((new ReflectionClass($this))->getMethods(ReflectionMethod::IS_PUBLIC))
                ->reject(fn (ReflectionMethod $method) => $method->isStatic()
                    || $method->isConstructor()
                    || $method->getDeclaringClass()->getName() === self::class
                    || in_array($method->getName(), ['rules', 'apply', 'withoutSorting', 'perPage', 'sortRule'], true))
                ->map(fn (ReflectionMethod $method) => $method->getName())
                ->all(),
            true,
        );
    }
}
