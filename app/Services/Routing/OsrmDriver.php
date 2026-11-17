<?php

namespace App\Services\Routing;

use App\Exceptions\MapServiceUnavailable;
use App\Exceptions\RouteNotFound;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Http;

/**
 * OSRM (Open Source Routing Machine) over its HTTP API. Step text is built
 * only from the maneuver type, direction, road name, and roundabout exit
 * that OSRM returns.
 */
class OsrmDriver implements RoutingDriver
{
    private const MAX_STEPS = 200;

    public function name(): string
    {
        return (string) config('ecomap.routing.osrm.name', 'OSRM');
    }

    public function attribution(): string
    {
        return (string) config('ecomap.routing.osrm.attribution');
    }

    public function routes(array $from, array $to, string $profile): array
    {
        /** @var array{url?: string|null, profile?: string}|null $server */
        $server = config("ecomap.routing.osrm.profiles.{$profile}");

        if (! is_array($server) || blank($server['url'] ?? null)) {
            throw new MapServiceUnavailable('Directions for this travel mode are not configured.');
        }

        $coordinates = sprintf('%.6f,%.6f;%.6f,%.6f', $from['lng'], $from['lat'], $to['lng'], $to['lat']);

        try {
            $response = Http::timeout((int) config('ecomap.routing.timeout', 8))
                ->withUserAgent((string) config('ecomap.http_user_agent'))
                ->acceptJson()
                ->get(rtrim((string) $server['url'], '/').'/route/v1/'.($server['profile'] ?? 'driving')."/{$coordinates}", [
                    'overview' => 'full',
                    'geometries' => 'geojson',
                    'alternatives' => 'true',
                    'steps' => 'true',
                ]);
        } catch (ConnectionException) {
            throw new MapServiceUnavailable('The routing service is not responding. Use an external map app for directions.');
        }

        $code = $response->json('code');

        if (in_array($code, ['NoRoute', 'NoSegment'], true)) {
            throw new RouteNotFound('No road route was found between these points. Try another start point or travel mode.');
        }

        if (! $response->successful() || $code !== 'Ok') {
            throw new MapServiceUnavailable('The routing service could not plan a route right now. Use an external map app for directions.');
        }

        return array_values(array_map(fn (array $route) => [
            'distance_m' => (int) round((float) ($route['distance'] ?? 0)),
            'duration_s' => (int) round((float) ($route['duration'] ?? 0)),
            'geometry' => [
                'type' => 'LineString',
                'coordinates' => LineCoordinates::from($route['geometry']['coordinates'] ?? []),
            ],
            'steps' => $this->steps($route),
        ], array_slice((array) $response->json('routes', []), 0, 3)));
    }

    /**
     * @param  array<string, mixed>  $route
     * @return list<array{instruction: string, distance_m: int, name: string|null}>
     */
    private function steps(array $route): array
    {
        $steps = [];

        foreach ($route['legs'] ?? [] as $leg) {
            foreach ($leg['steps'] ?? [] as $step) {
                $name = trim((string) ($step['name'] ?? '')) ?: null;
                $steps[] = [
                    'instruction' => $this->instruction((array) ($step['maneuver'] ?? []), $name),
                    'distance_m' => (int) round((float) ($step['distance'] ?? 0)),
                    'name' => $name,
                ];
            }
        }

        return array_slice($steps, 0, self::MAX_STEPS);
    }

    /**
     * @param  array<string, mixed>  $maneuver
     */
    private function instruction(array $maneuver, ?string $name): string
    {
        $type = (string) ($maneuver['type'] ?? '');
        $modifier = (string) ($maneuver['modifier'] ?? '');
        $onto = $name !== null ? " onto {$name}" : '';
        $direction = match ($modifier) {
            'uturn' => 'make a U-turn',
            'straight' => 'go straight',
            '' => 'continue',
            default => "turn {$modifier}",
        };

        return match ($type) {
            'depart' => $name !== null ? "Start on {$name}" : 'Start',
            'arrive' => in_array($modifier, ['left', 'right'], true) ? "Arrive at the report location, on the {$modifier}" : 'Arrive at the report location',
            'turn', 'end of road' => ucfirst($direction).$onto.($type === 'end of road' ? ' at the end of the road' : ''),
            'new name', 'continue', 'notification', 'use lane' => 'Continue'.($modifier !== '' && $modifier !== 'straight' ? " {$modifier}" : '').$onto,
            'merge' => 'Merge'.($modifier !== '' ? " {$modifier}" : '').$onto,
            'on ramp' => 'Take the ramp'.($modifier !== '' ? " on the {$modifier}" : '').$onto,
            'off ramp' => 'Take the exit'.($modifier !== '' ? " on the {$modifier}" : '').$onto,
            'fork' => 'Keep '.($modifier !== '' ? $modifier : 'straight').' at the fork'.$onto,
            'roundabout', 'rotary' => isset($maneuver['exit']) ? "At the roundabout, take exit {$maneuver['exit']}{$onto}" : "Enter the roundabout{$onto}",
            'exit roundabout', 'exit rotary' => "Exit the roundabout{$onto}",
            default => ucfirst($direction).$onto,
        };
    }
}
