<?php

namespace App\Exceptions;

use Exception;
use Illuminate\Http\JsonResponse;

/**
 * The routing service answered, but found no road or path between the two
 * points (for example, the start point is on another island).
 */
class RouteNotFound extends Exception
{
    public function render(): JsonResponse
    {
        return response()->json(['message' => $this->getMessage()], 422);
    }

    /**
     * An expected answer, not an application error.
     */
    public function report(): bool
    {
        return true;
    }
}
