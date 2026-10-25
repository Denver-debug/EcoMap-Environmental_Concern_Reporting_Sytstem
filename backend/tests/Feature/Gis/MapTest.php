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

describe('map viewport', function () {
    it('limits MENRO markers to the requested area', function () {
        $admin = User::factory()->menroAdmin($this->office)->create();
        EnvironmentalConcern::factory()->inMunicipality($this->municipality)->create(['latitude' => 12.9731, 'longitude' => 121.4790]);
        EnvironmentalConcern::factory()->inMunicipality($this->municipality)->create(['latitude' => 12.9100, 'longitude' => 121.4200]);

        $this->actingAs($admin)->getJson(route('api.menro.map', ['bbox' => '12.95,121.45,12.99,121.50']))
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.lat', 12.9731)
            ->assertJsonPath('meta.truncated', false)
            ->assertJsonPath('meta.count', 1);
    });

    it('cannot be narrowed to reveal a more exact public location', function () {
        EnvironmentalConcern::factory()->inMunicipality($this->municipality)->withStatus(ConcernStatus::Verified)
            ->create(['latitude' => 12.9714900, 'longitude' => 121.4790000]);

        $count = fn (string $south) => $this->actingAs($this->resident)
            ->getJson(route('api.map.concerns', ['bbox' => "{$south},121.47,12.98,121.49"]))
            ->assertOk()
            ->json('meta.count');

        // The marker is published as 12.971. Edges either side of the exact
        // latitude (12.97149) give the same answer while they stay within the
        // 12.971 rounding cell, so the exact value cannot be bisected out.
        expect($count('12.97140'))->toBe(1)
            ->and($count('12.97150'))->toBe(1)
            ->and($count('12.97160'))->toBe(1)
            ->and($count('12.97200'))->toBe(0);
    });

    it('rejects a malformed or inverted area', function (string $bbox) {
        $this->actingAs($this->resident)->getJson(route('api.map.concerns', ['bbox' => $bbox]))
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['bbox']);
    })->with(['12.9,121.4,12.8,121.5', 'north,121.4,12.9,121.5', '12.9,121.4,12.95']);

    it('says when more reports matched than one response carries', function () {
        config(['ecomap.map.marker_limit' => 2]);
        EnvironmentalConcern::factory()->count(3)->inMunicipality($this->municipality)->withStatus(ConcernStatus::Verified)->create();

        $this->actingAs($this->resident)->getJson(route('api.map.concerns'))
            ->assertJsonCount(2, 'data')
            ->assertJsonPath('meta.truncated', true)
            ->assertJsonPath('meta.limit', 2);
    });

    it('leaves report lists unaffected by a map area', function () {
        $admin = User::factory()->menroAdmin($this->office)->create();
        EnvironmentalConcern::factory()->inMunicipality($this->municipality)->create(['latitude' => 12.9100, 'longitude' => 121.4200]);

        $this->actingAs($admin)->getJson(route('api.menro.concerns.index', ['bbox' => '12.95,121.45,12.99,121.50']))
            ->assertOk()
            ->assertJsonCount(1, 'data');
    });

    it('includes the category colour for markers', function () {
        $this->category->update(['color' => '#1570b3']);
        EnvironmentalConcern::factory()->inMunicipality($this->municipality)->withStatus(ConcernStatus::Verified)
            ->create(['concern_category_id' => $this->category->id]);

        $this->actingAs($this->resident)->getJson(route('api.map.concerns'))
            ->assertJsonPath('data.0.category.color', '#1570b3');
    });
});
