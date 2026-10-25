<?php

use App\Enums\ConcernStatus;
use App\Models\Barangay;
use App\Models\ConcernCategory;
use App\Models\EnvironmentalConcern;
use App\Models\Municipality;
use App\Models\User;

beforeEach(function () {
    ['municipality' => $this->municipality, 'office' => $this->office, 'barangay' => $this->barangay] = createTenant();
    ['municipality' => $this->foreignMunicipality] = createTenant();
    $this->resident = User::factory()->community($this->municipality)->create();
    $this->category = ConcernCategory::factory()->create();
});

it('returns the configured map settings with an unverified boundary flag', function () {
    $this->municipality->forceFill([
        'boundary_geojson' => json_encode(['type' => 'Polygon', 'coordinates' => [[[121.4, 12.9], [121.5, 12.9], [121.5, 13.0], [121.4, 12.9]]]]),
        'boundary_verified' => false,
        'boundary_source' => 'Illustrative demo outline',
    ])->save();

    $this->actingAs($this->resident)->getJson(route('api.map.municipality', $this->municipality))
        ->assertOk()
        ->assertJsonPath('data.center.lat', 12.9726)
        ->assertJsonPath('data.boundary_verified', false)
        ->assertJsonPath('data.boundary.type', 'Polygon')
        ->assertJsonPath('data.barangays.0.id', $this->barangay->id)
        ->assertJsonPath('data.verification_points', 25);
});

it('lets the browser revalidate unchanged map settings', function () {
    $etag = $this->actingAs($this->resident)->getJson(route('api.map.municipality', $this->municipality))
        ->assertOk()
        ->assertHeader('ETag')
        ->headers->get('ETag');

    $this->actingAs($this->resident)
        ->getJson(route('api.map.municipality', $this->municipality), ['If-None-Match' => $etag])
        ->assertStatus(304);
});

it('returns 404 for the map of a municipality that is not onboarded', function () {
    $inactive = Municipality::factory()->inactive()->create();

    $this->actingAs($this->resident)->getJson(route('api.map.municipality', $inactive))->assertNotFound();
});

it('shows verified reports as approximate, private-safe markers', function () {
    $other = User::factory()->community($this->municipality)->create(['name' => 'Private Person']);
    EnvironmentalConcern::factory()->inMunicipality($this->municipality)->reportedBy($other)->withStatus(ConcernStatus::Verified)->create([
        'latitude' => 12.9731234,
        'longitude' => 121.4790987,
        'description' => 'Sensitive description that must stay private',
    ]);
    EnvironmentalConcern::factory()->inMunicipality($this->municipality)->reportedBy($other)->create();
    EnvironmentalConcern::factory()->inMunicipality($this->municipality)->reportedBy($other)->withStatus(ConcernStatus::Rejected)->create();

    $response = $this->actingAs($this->resident)->getJson(route('api.map.concerns'))
        ->assertOk()
        ->assertJsonCount(1, 'data')
        ->assertJsonPath('data.0.id', null)
        ->assertJsonPath('data.0.lat', 12.973)
        ->assertJsonPath('data.0.lng', 121.479)
        ->assertJsonPath('data.0.approximate', true);

    expect($response->getContent())
        ->not->toContain('Private Person')
        ->not->toContain('Sensitive description')
        ->not->toContain($other->email);
});

it('includes the viewer\'s own reports in every status with exact coordinates', function () {
    $mine = EnvironmentalConcern::factory()->inMunicipality($this->municipality)->reportedBy($this->resident)->create([
        'latitude' => 12.9731234,
    ]);

    $this->actingAs($this->resident)->getJson(route('api.map.concerns'))
        ->assertOk()
        ->assertJsonCount(1, 'data')
        ->assertJsonPath('data.0.id', $mine->id)
        ->assertJsonPath('data.0.is_mine', true)
        ->assertJsonPath('data.0.lat', 12.9731234);
});

it('filters markers by category, barangay, status, and date', function () {
    $otherCategory = ConcernCategory::factory()->create();
    $otherBarangay = Barangay::factory()->create(['municipality_id' => $this->municipality->id]);
    EnvironmentalConcern::factory()->inBarangay($this->barangay)->withStatus(ConcernStatus::Resolved)->create(['concern_category_id' => $this->category->id, 'submitted_at' => now()->subDays(2)]);
    EnvironmentalConcern::factory()->inBarangay($otherBarangay)->withStatus(ConcernStatus::Verified)->create(['concern_category_id' => $otherCategory->id]);
    EnvironmentalConcern::factory()->inBarangay($this->barangay)->withStatus(ConcernStatus::Verified)->create(['concern_category_id' => $this->category->id, 'submitted_at' => now()->subMonths(3)]);

    $this->actingAs($this->resident)->getJson(route('api.map.concerns', ['category_id' => $this->category->id]))->assertJsonCount(2, 'data');
    $this->actingAs($this->resident)->getJson(route('api.map.concerns', ['barangay_id' => $otherBarangay->id]))->assertJsonCount(1, 'data');
    $this->actingAs($this->resident)->getJson(route('api.map.concerns', ['status' => 'resolved']))->assertJsonCount(1, 'data');
    $this->actingAs($this->resident)->getJson(route('api.map.concerns', ['from' => now()->subWeek()->toDateString()]))->assertJsonCount(2, 'data');
});

it('never mixes in another municipality\'s markers', function () {
    EnvironmentalConcern::factory()->inMunicipality($this->foreignMunicipality)->withStatus(ConcernStatus::Verified)->create();

    $this->actingAs($this->resident)->getJson(route('api.map.concerns'))->assertJsonCount(0, 'data');
});

describe('MENRO map', function () {
    it('shows every status with exact coordinates to the administrator', function () {
        $admin = User::factory()->menroAdmin($this->office)->create();
        EnvironmentalConcern::factory()->inMunicipality($this->municipality)->create(['latitude' => 12.9731234]);
        EnvironmentalConcern::factory()->inMunicipality($this->foreignMunicipality)->create();

        $this->actingAs($admin)->getJson(route('api.menro.map'))
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.lat', 12.9731234);
    });

    it('returns 403 for a municipality outside the user\'s offices', function () {
        $admin = User::factory()->menroAdmin($this->office)->create();

        $this->actingAs($admin)->getJson(route('api.menro.map', ['municipality_id' => $this->foreignMunicipality->id]))->assertForbidden();
    });

    it('returns 403 to community members', function () {
        $this->actingAs($this->resident)->getJson(route('api.menro.map'))->assertForbidden();
    });
});
