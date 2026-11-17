<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\EnvironmentalConcern;
use App\Traits\ApiResponses;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Foundation\Auth\Access\AuthorizesRequests;

/**
 * Base class for the version 1 API controllers: shared response helpers
 * and authorization checks.
 */
abstract class ApiController extends Controller
{
    use ApiResponses, AuthorizesRequests;

    /**
     * Whether the signed-in user may perform $ability: true or false
     * instead of an exception. isAble('view', $concern) asks the policy.
     */
    protected function isAble(string $ability, mixed $target = []): bool
    {
        try {
            $this->authorize($ability, $target);

            return true;
        } catch (AuthorizationException) {
            return false;
        }
    }

    /**
     * Respond 404 for reports outside the user's jurisdiction, so other
     * tenants cannot learn that a record exists. Action-level checks that
     * follow use 403.
     */
    protected function ensureVisible(EnvironmentalConcern $concern): void
    {
        abort_unless($this->isAble('view', $concern), 404);
    }

    /**
     * The `meta` block the SPA's pagination control reads, for endpoints
     * that return a custom body instead of a resource collection.
     *
     * @param  LengthAwarePaginator<array-key, mixed>  $paginator
     * @return array{current_page: int, last_page: int, per_page: int, total: int}
     */
    protected function paginationMeta(LengthAwarePaginator $paginator): array
    {
        return [
            'current_page' => $paginator->currentPage(),
            'last_page' => $paginator->lastPage(),
            'per_page' => $paginator->perPage(),
            'total' => $paginator->total(),
        ];
    }
}
