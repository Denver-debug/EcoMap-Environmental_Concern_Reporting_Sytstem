<?php

namespace App\Http\Controllers\Api\V1\Menro;

use App\Http\Controllers\Controller;
use App\Models\EnvironmentalConcern;
use App\Services\GeoLocator;
use App\Services\Routing\RoutingService;
use App\Services\SystemSettings;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/**
 * Road directions from the officer's current position to a report. The
 * destination is always the report's own stored location: a client cannot
 * route to coordinates of a report it may not open.
 */
class ConcernRouteController extends Controller
{
    public function __invoke(Request $request, EnvironmentalConcern $concern, RoutingService $routing, SystemSettings $settings, GeoLocator $geo): JsonResponse
    {
        $this->ensureVisible($concern);
        Gate::authorize('navigate', $concern);

        $validated = $request->validate([
            'from_lat' => ['required', 'numeric', 'between:-90,90'],
            'from_lng' => ['required', 'numeric', 'between:-180,180'],
            'profile' => ['nullable', Rule::in(['driving', 'walking'])],
        ]);

        $from = ['lat' => (float) $validated['from_lat'], 'lng' => (float) $validated['from_lng']];
        $to = ['lat' => (float) $concern->latitude, 'lng' => (float) $concern->longitude];
        $maxKilometres = (float) config('ecomap.routing.max_distance_km', 300);

        if ($geo->distanceKm($from['lat'], $from['lng'], $to['lat'], $to['lng']) > $maxKilometres) {
            throw ValidationException::withMessages([
                'from_lat' => sprintf('The start point is more than %d km from the report. Choose a closer start point or use an external map app.', $maxKilometres),
            ]);
        }

        $profile = $validated['profile'] ?? (string) $settings->get('navigation.default_profile');

        return response()->json(['data' => [
            ...$routing->route($from, $to, $profile),
            'destination' => $to,
        ]]);
    }
}
