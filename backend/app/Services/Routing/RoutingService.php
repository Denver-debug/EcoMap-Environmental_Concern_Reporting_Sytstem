<?php

namespace App\Services\Routing;

use App\Exceptions\MapServiceUnavailable;
use App\Exceptions\RouteNotFound;
use App\Services\SystemSettings;

/**
 * Road routes from a MENRO officer's position to a report, through the
 * configured provider. Origins are passed straight through: they are not
 * logged, cached, or stored.
 */
class RoutingService
{
    public function __construct(private readonly SystemSettings $settings) {}

    /**
     * @param  array{lat: float, lng: float}  $from
     * @param  array{lat: float, lng: float}  $to
     * @return array{provider: string, profile: string, traffic_aware: false, attribution: string, routes: list<array<string, mixed>>}
     *
     * @throws MapServiceUnavailable
     * @throws RouteNotFound
     */
    public function route(array $from, array $to, string $profile): array
    {
        if (! $this->settings->routingAvailable()) {
            throw new MapServiceUnavailable('In-app directions are turned off. Use an external map app instead.');
        }

        $driver = $this->driver();
        $routes = $driver->routes($from, $to, $profile);

        if ($routes === []) {
            throw new RouteNotFound('No road route was found between these points. Try another start point or travel mode.');
        }

        return [
            'provider' => $driver->name(),
            'profile' => $profile,
            // None of the supported providers use live traffic data.
            'traffic_aware' => false,
            'attribution' => $driver->attribution(),
            'routes' => $routes,
        ];
    }

    private function driver(): RoutingDriver
    {
        return match (config('ecomap.routing.driver')) {
            'openrouteservice' => app(OpenRouteServiceDriver::class),
            default => app(OsrmDriver::class),
        };
    }
}
