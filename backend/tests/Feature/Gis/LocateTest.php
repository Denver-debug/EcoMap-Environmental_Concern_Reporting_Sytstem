<?php

use App\Models\Barangay;
use App\Models\User;

beforeEach(function () {
    ['municipality' => $this->municipality, 'barangay' => $this->barangay] = createTenant();
    ['municipality' => $this->neighbour] = createTenant();
    $this->resident = User::factory()->community($this->municipality)->create();
});

it('finds the municipality whose boundary holds the point and the barangay by boundary', function () {
    $square = fn (float $west, float $south, float $east, float $north) => json_encode(['type' => 'Polygon', 'coordinates' => [[
        [$west, $south], [$east, $south], [$east, $north], [$west, $north], [$west, $south],
    ]]]);
    $this->neighbour->forceFill(['boundary_geojson' => $square(121.4, 12.9, 121.5, 13.0)])->save();
    $this->municipality->forceFill(['boundary_geojson' => $square(121.5, 12.9, 121.6, 13.0)])->save();
    $inside = Barangay::factory()->create([
        'municipality_id' => $this->municipality->id,
        'boundary_geojson' => $square(121.55, 12.9, 121.6, 13.0),
    ]);

    $this->actingAs($this->resident)
        ->getJson(route('api.map.locate', ['lat' => 12.95, 'lng' => 121.57]))
        ->assertOk()
        ->assertJsonPath('data.municipality.id', $this->municipality->id)
        ->assertJsonPath('data.barangay.id', $inside->id)
        ->assertJsonPath('data.barangay.match', 'boundary');
});

it('suggests the barangay with the nearest centroid when none has a boundary', function () {
    $this->neighbour->forceFill(['is_active' => false])->save();
    $this->barangay->forceFill(['centroid_lat' => 12.95, 'centroid_lng' => 121.45])->save();
    $near = Barangay::factory()->create(['municipality_id' => $this->municipality->id, 'centroid_lat' => 12.98, 'centroid_lng' => 121.48]);

    $this->actingAs($this->resident)
        ->getJson(route('api.map.locate', ['lat' => 12.975, 'lng' => 121.479]))
        ->assertOk()
        ->assertJsonPath('data.municipality.id', $this->municipality->id)
        ->assertJsonPath('data.barangay.id', $near->id)
        ->assertJsonPath('data.barangay.match', 'nearest');
});

it('finds nothing far outside every covered municipality', function () {
    $this->actingAs($this->resident)
        ->getJson(route('api.map.locate', ['lat' => 14.6, 'lng' => 121.0]))
        ->assertOk()
        ->assertJsonPath('data.municipality', null)
        ->assertJsonPath('data.barangay', null);
});

it('validates the coordinates', function () {
    $this->actingAs($this->resident)
        ->getJson(route('api.map.locate', ['lat' => 120, 'lng' => 121.0]))
        ->assertUnprocessable()
        ->assertJsonValidationErrors('lat');
});
