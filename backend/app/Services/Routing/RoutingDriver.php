<?php

namespace App\Services\Routing;

use App\Exceptions\MapServiceUnavailable;
use App\Exceptions\RouteNotFound;

/**
 * A road routing provider. Implementations return provider data in one
 * shape and never invent distances, durations, or instructions.
 */
interface RoutingDriver
{
    /**
     * @param  array{lat: float, lng: float}  $from
     * @param  array{lat: float, lng: float}  $to
     * @return list<array{distance_m: int, duration_s: int, geometry: array{type: string, coordinates: list<array{0: float, 1: float}>}, steps: list<array{instruction: string, distance_m: int, name: string|null}>}>
     *
     * @throws MapServiceUnavailable
     * @throws RouteNotFound
     */
    public function routes(array $from, array $to, string $profile): array;

    public function name(): string;

    public function attribution(): string;
}
