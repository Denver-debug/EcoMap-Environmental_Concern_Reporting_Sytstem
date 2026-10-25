<?php

namespace App\Exceptions;

use Exception;
use Illuminate\Http\JsonResponse;

/**
 * An external map service (routing, geocoding) is switched off, failing,
 * or busy. Reported to the browser as 503 with a readable reason so the
 * interface can offer its fallback (manual pin, external directions).
 */
class MapServiceUnavailable extends Exception
{
    public function render(): JsonResponse
    {
        return response()->json(['message' => $this->getMessage()], 503);
    }

    /**
     * Expected operational condition, not an application error.
     */
    public function report(): bool
    {
        return true;
    }
}
