<?php

use App\Enums\ConcernStatus;
use App\Models\ConcernCategory;
use App\Models\EnvironmentalConcern;
use App\Models\User;

beforeEach(function () {
    ['municipality' => $this->municipality, 'office' => $this->office] = createTenant();
    ['municipality' => $this->foreignMunicipality, 'office' => $this->foreignOffice] = createTenant();

    $this->admin = User::factory()->menroAdmin($this->office)->create();
    $this->dumping = ConcernCategory::factory()->create(['name' => 'Illegal Dumping']);
    $this->burning = ConcernCategory::factory()->create(['name' => 'Waste Burning']);

    // At this latitude 0.001° is about 111 m; the radius is 250 m.
    $this->near = fn (float $lat, array $attributes = [], ?ConcernStatus $status = null) => EnvironmentalConcern::factory()
        ->inMunicipality($attributes['municipality'] ?? $this->municipality)
        ->withStatus($status ?? ConcernStatus::Verified)
        ->create([
            'concern_category_id' => $this->dumping->id,
            'latitude' => $lat,
            'longitude' => 121.4700,
            'submitted_at' => now()->subDay(),
            ...array_diff_key($attributes, ['municipality' => true]),
        ]);

    $this->concern = ($this->near)(12.9700, [], ConcernStatus::Submitted);
});

it('lists reports within the radius, same category first, then by distance', function () {
    $sameCategory = ($this->near)(12.9710);
    $closerOtherCategory = ($this->near)(12.9705, ['concern_category_id' => $this->burning->id], ConcernStatus::Submitted);

    ($this->near)(12.9730);                                                    // about 330 m away
    ($this->near)(12.9701, [], ConcernStatus::Rejected);
    ($this->near)(12.9702, [], ConcernStatus::Duplicate);
    ($this->near)(12.9703, ['submitted_at' => now()->subDays(120)]);           // outside the window
    ($this->near)(12.9700, ['municipality' => $this->foreignMunicipality]);   // another municipality

    $this->actingAs($this->admin)->getJson(route('api.menro.concerns.nearby', $this->concern))
        ->assertOk()
        ->assertJsonCount(2, 'data')
        ->assertJsonPath('data.0.id', $sameCategory->id)
        ->assertJsonPath('data.0.same_category', true)
        ->assertJsonPath('data.0.distance_m', 111)
        ->assertJsonPath('data.1.id', $closerOtherCategory->id)
        ->assertJsonPath('data.1.same_category', false)
        ->assertJsonPath('data.1.distance_m', 56)
        ->assertJsonPath('meta.radius_m', 250);
});

it('returns an empty list when nothing is nearby', function () {
    $this->actingAs($this->admin)->getJson(route('api.menro.concerns.nearby', $this->concern))
        ->assertOk()
        ->assertJsonCount(0, 'data');
});

it('answers 404 to administrators of another municipality', function () {
    $this->actingAs(User::factory()->menroAdmin($this->foreignOffice)->create())
        ->getJson(route('api.menro.concerns.nearby', $this->concern))
        ->assertNotFound();
});

it('is not available to assigned staff or the reporter', function () {
    $staff = User::factory()->menroStaff($this->office)->create();
    $assigned = ($this->near)(12.9706, ['assigned_to_id' => $staff->id], ConcernStatus::Assigned);

    $this->actingAs($staff)->getJson(route('api.menro.concerns.nearby', $assigned))->assertForbidden();
    $this->actingAs($this->concern->reporter)->getJson(route('api.menro.concerns.nearby', $this->concern))->assertForbidden();
});
