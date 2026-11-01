<?php

use App\Models\User;
use Illuminate\Routing\Route as RouteDefinition;
use Illuminate\Support\Facades\Route;

/**
 * @return array<string, string> "METHOD uri" => action, for one prefix
 */
function apiRoutes(string $prefix): array
{
    $routes = [];

    foreach (Route::getRoutes()->getRoutes() as $route) {
        /** @var RouteDefinition $route */
        $uri = $route->uri();

        if ($prefix === 'api/v1' ? ! str_starts_with($uri, 'api/v1/') : (! str_starts_with($uri, 'api/') || str_starts_with($uri, 'api/v1/'))) {
            continue;
        }

        $path = substr($uri, strlen($prefix));

        foreach (array_diff($route->methods(), ['HEAD']) as $method) {
            $routes["{$method} {$path}"] = $route->getActionName().' '.implode(',', $route->gatherMiddleware());
        }
    }

    ksort($routes);

    return $routes;
}

it('serves every endpoint under both /api and /api/v1 with the same controller and middleware', function () {
    $legacy = apiRoutes('api');

    expect($legacy)->not->toBeEmpty()
        ->and(apiRoutes('api/v1'))->toBe($legacy);
});

it('keeps the original route names for /api and prefixes the version 1 copies', function () {
    expect(route('api.reports.index', absolute: false))->toBe('/api/reports')
        ->and(route('v1.api.reports.index', absolute: false))->toBe('/api/v1/reports')
        ->and(route('api.menro.concerns.show', ['concern' => 7], absolute: false))->toBe('/api/menro/concerns/7')
        ->and(route('v1.api.menro.concerns.show', ['concern' => 7], absolute: false))->toBe('/api/v1/menro/concerns/7');
});

it('returns the same public data from both prefixes', function () {
    createTenant();

    $legacy = $this->getJson('/api/municipalities')->assertOk()->json();

    $this->getJson('/api/v1/municipalities')->assertOk()->assertExactJson($legacy);
});

it('protects version 1 endpoints exactly like the unversioned ones', function () {
    $this->getJson('/api/v1/auth/me')->assertUnauthorized()->assertExactJson(['message' => 'Unauthenticated.']);

    $this->actingAs(User::factory()->create())
        ->getJson('/api/v1/admin/overview')
        ->assertForbidden();
});

it('answers unknown version 1 paths with the standard 404 body', function () {
    $this->getJson('/api/v1/nothing-here')->assertNotFound()->assertExactJson(['message' => 'Not found.']);
});
