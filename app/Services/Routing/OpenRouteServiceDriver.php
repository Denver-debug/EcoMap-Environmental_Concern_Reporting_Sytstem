<?php

namespace App\Services\Routing;

use App\Exceptions\MapServiceUnavailable;
use App\Exceptions\RouteNotFound;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Http;

/**
 * openrouteservice directions. Needs ORS_API_KEY, which stays on the server.
 */
class OpenRouteServiceDriver implements RoutingDriver
{
    private const PROFILES = ['driving' => 'driving-car', 'walking' => 'foot-walking'];

    private const MAX_STEPS = 200;

    public function name(): string
    {
        return (string) config('ecomap.routing.openrouteservice.name', 'openrouteservice');
    }

    public function attribution(): string
    {
        return (string) config('ecomap.routing.openrouteservice.attribution');
    }

    public function routes(array $from, array $to, string $profile): array
    {
        $key = config('ecomap.routing.openrouteservice.key');

        if (blank($key)) {
            throw new MapServiceUnavailable('Directions are not configured on this server.');
        }

        try {
            $response = Http::baseUrl((string) config('ecomap.routing.openrouteservice.url'))
                ->timeout((int) config('ecomap.routing.timeout', 8))
                ->withHeaders(['Authorization' => $key])
                ->withUserAgent((string) config('ecomap.http_user_agent'))
                ->acceptJson()
                ->post('/v2/directions/'.(self::PROFILES[$profile] ?? 'driving-car').'/geojson', [
                    'coordinates' => [[$from['lng'], $from['lat']], [$to['lng'], $to['lat']]],
                    'instructions' => true,
                    'alternative_routes' => ['target_count' => 3, 'share_factor' => 0.6, 'weight_factor' => 1.6],
                ]);
        } catch (ConnectionException) {
            throw new MapServiceUnavailable('The routing service is not responding. Use an external map app for directions.');
        }

        // ORS reports "could not find routable point" and "route not found" as 404.
        if ($response->status() === 404) {
            throw new RouteNotFound('No road route was found between these points. Try another start point or travel mode.');
        }

        if (! $response->successful()) {
            throw new MapServiceUnavailable('The routing service could not plan a route right now. Use an external map app for directions.');
        }

        return array_values(array_map(function (array $feature) {
            $steps = [];

            foreach ($feature['properties']['segments'] ?? [] as $segment) {
                foreach ($segment['steps'] ?? [] as $step) {
                    $name = trim((string) ($step['name'] ?? ''));
                    $steps[] = [
                        'instruction' => (string) ($step['instruction'] ?? ''),
                        'distance_m' => (int) round((float) ($step['distance'] ?? 0)),
                        'name' => $name === '' || $name === '-' ? null : $name,
                    ];
                }
            }

            return [
                'distance_m' => (int) round((float) ($feature['properties']['summary']['distance'] ?? 0)),
                'duration_s' => (int) round((float) ($feature['properties']['summary']['duration'] ?? 0)),
                'geometry' => [
                    'type' => 'LineString',
                    'coordinates' => LineCoordinates::from($feature['geometry']['coordinates'] ?? []),
                ],
                'steps' => array_slice($steps, 0, self::MAX_STEPS),
            ];
        }, array_slice((array) $response->json('features', []), 0, 3)));
    }
}
