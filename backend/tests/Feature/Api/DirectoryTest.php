<?php

use App\Models\Barangay;
use App\Models\ConcernCategory;
use App\Models\Municipality;
use Illuminate\Support\Facades\DB;

it('lists only active municipalities without boundary payloads', function () {
    ['municipality' => $active] = createTenant();
    Municipality::factory()->inactive()->create();

    $this->getJson(route('api.municipalities.index'))
        ->assertOk()
        ->assertJsonCount(1, 'data')
        ->assertJsonPath('data.0.id', $active->id)
        ->assertJsonPath('data.0.office.name', 'MENRO '.$active->name)
        ->assertJsonMissingPath('data.0.boundary_geojson');
});

it('flags a configured boundary without loading the geometry', function () {
    ['municipality' => $withBoundary] = createTenant();
    ['municipality' => $withoutBoundary] = createTenant();
    $withBoundary->forceFill(['boundary_geojson' => json_encode(['type' => 'Polygon', 'coordinates' => [[[121.4, 12.9], [121.5, 12.9], [121.5, 13.0], [121.4, 12.9]]]])])->save();

    DB::enableQueryLog();
    $response = $this->getJson(route('api.municipalities.index'))->assertOk();

    $flags = collect($response->json('data'))->pluck('has_boundary', 'id');
    expect($flags[$withBoundary->id])->toBeTrue()
        ->and($flags[$withoutBoundary->id])->toBeFalse()
        ->and(collect(DB::getQueryLog())->pluck('query'))->each->not->toMatch('/select\s+\*\s+from\s+["`]municipalities["`]/i');
});

it('returns an empty list when no municipality is onboarded', function () {
    Municipality::factory()->inactive()->create();

    $this->getJson(route('api.municipalities.index'))
        ->assertOk()
        ->assertExactJson(['data' => []]);
});

it('gives registration the id and name without internal columns', function () {
    ['municipality' => $municipality] = createTenant();

    $this->getJson(route('api.municipalities.index'))
        ->assertOk()
        ->assertJsonPath('data.0.id', $municipality->id)
        ->assertJsonPath('data.0.name', $municipality->name)
        ->assertJsonMissingPath('data.0.boundary_geojson')
        ->assertJsonMissingPath('data.0.created_at')
        ->assertJsonMissingPath('data.0.updated_at')
        ->assertJsonMissingPath('data.0.office.created_at');
});

it('lists the active barangays of a municipality', function () {
    ['municipality' => $municipality, 'barangay' => $barangay] = createTenant();
    Barangay::factory()->create(['municipality_id' => $municipality->id, 'is_active' => false]);
    Barangay::factory()->create();

    $this->getJson(route('api.municipalities.barangays', $municipality))
        ->assertOk()
        ->assertJsonCount(1, 'data')
        ->assertJsonPath('data.0.id', $barangay->id);
});

it('returns 404 for barangays of a municipality that is not onboarded', function () {
    $inactive = Municipality::factory()->inactive()->create();

    $this->getJson(route('api.municipalities.barangays', $inactive))->assertNotFound();
});

it('lists active concern categories in display order', function () {
    ConcernCategory::factory()->create(['name' => 'Second', 'slug' => 'second', 'sort_order' => 2]);
    ConcernCategory::factory()->create(['name' => 'First', 'slug' => 'first', 'sort_order' => 1]);
    ConcernCategory::factory()->create(['is_active' => false]);

    $this->getJson(route('api.categories.index'))
        ->assertOk()
        ->assertJsonCount(2, 'data')
        ->assertJsonPath('data.0.name', 'First');
});
