<?php

use App\Models\Barangay;
use App\Models\ConcernCategory;
use App\Models\Municipality;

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
