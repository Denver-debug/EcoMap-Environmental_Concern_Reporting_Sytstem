<?php

namespace App\Http\Filters\V1;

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
     * Orders the query from ?sort. Child classes decide which orders exist.
     */
    protected function sort(string $value): void {}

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
                    || in_array($method->getName(), ['rules', 'apply', 'withoutSorting', 'perPage'], true))
                ->map(fn (ReflectionMethod $method) => $method->getName())
                ->all(),
            true,
        );
    }
}
