<?php

use App\Enums\ConcernStatus;
use App\Models\ConcernAssignment;
use App\Models\EnvironmentalConcern;
use App\Models\User;
use App\Services\SystemSettings;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;

beforeEach(function () {
    ['municipality' => $this->municipality, 'office' => $this->office] = createTenant();
    ['office' => $this->foreignOffice] = createTenant();

    config([
        'ecomap.routing.driver' => 'osrm',
        'ecomap.routing.osrm.profiles.driving.url' => 'https://osrm.test/routed-car',
        'ecomap.routing.osrm.profiles.walking.url' => 'https://osrm.test/routed-foot',
    ]);

    $this->admin = User::factory()->menroAdmin($this->office)->create();
    $this->staff = User::factory()->menroStaff($this->office)->create();
    $this->concern = EnvironmentalConcern::factory()->inMunicipality($this->municipality)->withStatus(ConcernStatus::Assigned)
        ->create(['latitude' => 12.9731000, 'longitude' => 121.4790000, 'assigned_to_id' => $this->staff->id]);
    $this->from = ['from_lat' => 12.9600, 'from_lng' => 121.4600];
});

function osrmRoute(): array
{
    return [
        'code' => 'Ok',
        'routes' => [
            [
                'distance' => 2310.4,
                'duration' => 312.7,
                'geometry' => ['type' => 'LineString', 'coordinates' => [[121.46, 12.96], [121.47, 12.965], [121.479, 12.9731]]],
                'legs' => [[
                    'steps' => [
                        ['distance' => 800.2, 'name' => 'National Highway', 'maneuver' => ['type' => 'depart', 'location' => [121.46, 12.96]]],
                        ['distance' => 1510.2, 'name' => 'Rizal Street', 'maneuver' => ['type' => 'turn', 'modifier' => 'left']],
                        ['distance' => 0, 'name' => '', 'maneuver' => ['type' => 'arrive', 'modifier' => 'right']],
                    ],
                ]],
            ],
            ['distance' => 2900, 'duration' => 380, 'geometry' => ['type' => 'LineString', 'coordinates' => [[121.46, 12.96], [121.479, 12.9731]]], 'legs' => []],
        ],
    ];
}

it('plans road routes from the officer to the report', function () {
    Http::fake(['osrm.test/*' => Http::response(osrmRoute())]);

    $this->actingAs($this->admin)
        ->getJson(route('api.menro.concerns.route', [$this->concern, ...$this->from]))
        ->assertOk()
        ->assertJsonPath('data.provider', 'OSRM')
        ->assertJsonPath('data.traffic_aware', false)
        ->assertJsonPath('data.destination', ['lat' => 12.9731, 'lng' => 121.479])
        ->assertJsonCount(2, 'data.routes')
        ->assertJsonPath('data.routes.0.distance_m', 2310)
        ->assertJsonPath('data.routes.0.duration_s', 313)
        ->assertJsonPath('data.routes.0.geometry.type', 'LineString')
        ->assertJsonPath('data.routes.0.steps.0.instruction', 'Start on National Highway')
        ->assertJsonPath('data.routes.0.steps.1.instruction', 'Turn left onto Rizal Street')
        ->assertJsonPath('data.routes.0.steps.2.instruction', 'Arrive at the report location, on the right');

    // The destination sent to the provider is the report's stored location.
    Http::assertSent(fn (Request $request) => str_contains($request->url(), '/routed-car/route/v1/driving/121.460000,12.960000;121.479000,12.973100')
        && $request->hasHeader('User-Agent'));
});

it('routes to the stored location even if the client sends other coordinates', function () {
    Http::fake(['osrm.test/*' => Http::response(osrmRoute())]);

    $this->actingAs($this->admin)
        ->getJson(route('api.menro.concerns.route', [$this->concern, ...$this->from, 'to_lat' => 14.6, 'to_lng' => 121.0, 'latitude' => 14.6]))
        ->assertOk()
        ->assertJsonPath('data.destination.lat', 12.9731);

    Http::assertSent(fn (Request $request) => str_contains($request->url(), ';121.479000,12.973100'));
});

it('uses the walking server for walking directions', function () {
    Http::fake(['osrm.test/*' => Http::response(osrmRoute())]);

    $this->actingAs($this->staff)
        ->getJson(route('api.menro.concerns.route', [$this->concern, ...$this->from, 'profile' => 'walking']))
        ->assertOk()
        ->assertJsonPath('data.profile', 'walking');

    Http::assertSent(fn (Request $request) => str_contains($request->url(), '/routed-foot/'));
});

it('lets the assigned staff member and system administrators navigate', function (string $who) {
    Http::fake(['osrm.test/*' => Http::response(osrmRoute())]);
    $user = $who === 'staff' ? $this->staff : User::factory()->systemAdmin()->create();

    $this->actingAs($user)->getJson(route('api.menro.concerns.route', [$this->concern, ...$this->from]))->assertOk();
})->with(['staff', 'system admin']);

it('refuses everyone outside the report\'s jurisdiction or assignment', function () {
    Http::fake();

    // Another municipality's administrator cannot learn the report exists.
    $foreignAdmin = User::factory()->menroAdmin($this->foreignOffice)->create();
    $this->actingAs($foreignAdmin)->getJson(route('api.menro.concerns.route', [$this->concern, ...$this->from]))->assertNotFound();

    // Staff who are not assigned cannot see it either.
    $otherStaff = User::factory()->menroStaff($this->office)->create();
    $this->actingAs($otherStaff)->getJson(route('api.menro.concerns.route', [$this->concern, ...$this->from]))->assertNotFound();

    // A previous assignee keeps read access but no longer navigates there.
    $previous = User::factory()->menroStaff($this->office)->create();
    ConcernAssignment::query()->create([
        'environmental_concern_id' => $this->concern->id,
        'assigned_to_id' => $previous->id,
        'assigned_at' => now()->subDays(3),
        'ended_at' => now()->subDay(),
    ]);
    $this->actingAs($previous)->getJson(route('api.menro.concerns.route', [$this->concern, ...$this->from]))->assertForbidden();

    // The reporter sees their report but gets no officer navigation.
    $this->actingAs($this->concern->reporter)->getJson(route('api.menro.concerns.route', [$this->concern, ...$this->from]))->assertForbidden();

    Http::assertNothingSent();
});

it('explains when the routing service fails or finds no route', function () {
    Http::fakeSequence('osrm.test/*')
        ->push('Service unavailable', 503)
        ->push(['code' => 'NoRoute', 'message' => 'Impossible route between points'], 400);

    $this->actingAs($this->admin)->getJson(route('api.menro.concerns.route', [$this->concern, ...$this->from]))
        ->assertStatus(503)
        ->assertJsonPath('message', 'The routing service could not plan a route right now. Use an external map app for directions.');

    $this->actingAs($this->admin)->getJson(route('api.menro.concerns.route', [$this->concern, ...$this->from]))
        ->assertUnprocessable()
        ->assertJsonPath('message', 'No road route was found between these points. Try another start point or travel mode.');
});

it('answers 503 when an administrator has turned routing off', function () {
    Http::fake();
    app(SystemSettings::class)->update(['navigation.routing_enabled' => false], User::factory()->systemAdmin()->create());

    $this->actingAs($this->admin)->getJson(route('api.menro.concerns.route', [$this->concern, ...$this->from]))
        ->assertStatus(503)
        ->assertJsonPath('message', 'In-app directions are turned off. Use an external map app instead.');

    Http::assertNothingSent();
});

it('validates the start point', function () {
    Http::fake();

    $this->actingAs($this->admin)->getJson(route('api.menro.concerns.route', [$this->concern, 'from_lat' => 95, 'from_lng' => 121.4]))
        ->assertUnprocessable()
        ->assertJsonValidationErrors(['from_lat']);

    // Davao, about 800 km away, is too far for officer navigation to a Gloria report.
    $this->actingAs($this->admin)->getJson(route('api.menro.concerns.route', [$this->concern, 'from_lat' => 7.1907, 'from_lng' => 125.4553]))
        ->assertUnprocessable()
        ->assertJsonValidationErrors(['from_lat']);

    Http::assertNothingSent();
});

it('supports openrouteservice with a server-side key', function () {
    config(['ecomap.routing.driver' => 'openrouteservice', 'ecomap.routing.openrouteservice.key' => 'secret-key', 'ecomap.routing.openrouteservice.url' => 'https://ors.test']);
    Http::fake(['ors.test/*' => Http::response([
        'features' => [[
            'geometry' => ['type' => 'LineString', 'coordinates' => [[121.46, 12.96], [121.479, 12.9731]]],
            'properties' => [
                'summary' => ['distance' => 2500.0, 'duration' => 330.0],
                'segments' => [['steps' => [['distance' => 2500.0, 'instruction' => 'Head north on Rizal Street', 'name' => 'Rizal Street']]]],
            ],
        ]],
    ])]);

    $response = $this->actingAs($this->admin)->getJson(route('api.menro.concerns.route', [$this->concern, ...$this->from]))
        ->assertOk()
        ->assertJsonPath('data.provider', 'openrouteservice')
        ->assertJsonPath('data.routes.0.steps.0.instruction', 'Head north on Rizal Street');

    expect($response->getContent())->not->toContain('secret-key');
    Http::assertSent(fn (Request $request) => $request->hasHeader('Authorization', 'secret-key') && str_contains($request->url(), '/v2/directions/driving-car/geojson'));
});
