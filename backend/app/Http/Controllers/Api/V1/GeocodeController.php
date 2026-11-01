<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Services\Geocoder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * Readable place name for a pin, shown while a resident sets a report
 * location. The coordinates are not stored or linked to the user here.
 */
class GeocodeController extends Controller
{
    public function __invoke(Request $request, Geocoder $geocoder): JsonResponse
    {
        $validated = $request->validate([
            'lat' => ['required', 'numeric', 'between:-90,90'],
            'lng' => ['required', 'numeric', 'between:-180,180'],
        ]);

        return response()->json(['data' => $geocoder->reverse((float) $validated['lat'], (float) $validated['lng'])]);
    }
}
