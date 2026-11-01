<?php

namespace App\Models\Concerns;

use App\Http\Filters\V1\QueryFilter;
use Illuminate\Database\Eloquent\Attributes\Scope;
use Illuminate\Database\Eloquent\Builder;

/**
 * Model::query()->filter($filters) applies the query-string filters.
 */
trait Filterable
{
    /**
     * @param  Builder<self>  $query
     * @param  QueryFilter<self>  $filters
     */
    #[Scope]
    protected function filter(Builder $query, QueryFilter $filters): void
    {
        $filters->apply($query);
    }
}
