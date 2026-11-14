<?php

use App\Models\ConcernCategory;
use App\Models\District;
use App\Models\EnvironmentalConcern;
use App\Models\Municipality;
use App\Models\Province;
use App\Models\User;

beforeEach(function () {
    $this->systemAdmin = User::factory()->systemAdmin()->create();
    $this->district = District::factory()->create(['name' => '2nd District']);
});

function onboardingPayload(array $overrides = []): array
{
    return [
        'province_id' => test()->district->province_id,
        'district_id' => test()->district->id,
        'name' => 'Bansud',
        'timezone' => 'Asia/Manila',
        'center_lat' => 12.86,
        'center_lng' => 121.46,
        'default_zoom' => 13,
        'is_active' => true,
        'office' => ['name' => 'MENRO Bansud', 'email' => 'menro.bansud@example.org'],
        'barangays' => ['Alcadesma', 'Bato', 'Conrazon', 'Bato'],
        ...$overrides,
    ];
}

it('onboards a municipality with its office and barangays', function () {
    $this->actingAs($this->systemAdmin)->postJson(route('api.admin.municipalities.store'), onboardingPayload())
        ->assertCreated()
        ->assertJsonPath('data.name', 'Bansud')
        ->assertJsonPath('data.slug', 'bansud')
        ->assertJsonPath('data.office.name', 'MENRO Bansud')
        ->assertJsonPath('data.barangays_count', 3)
        ->assertJsonPath('data.is_active', true);

    expect(Municipality::query()->where('name', 'Bansud')->sole()->onboarded_at)->not->toBeNull();
});

it('lets residents report in a newly onboarded municipality without code changes', function () {
    $this->actingAs($this->systemAdmin)->postJson(route('api.admin.municipalities.store'), onboardingPayload())->assertCreated();
    $municipality = Municipality::query()->where('name', 'Bansud')->sole();
    $barangay = $municipality->barangays()->firstOrFail();
    $category = ConcernCategory::factory()->create();

    $this->withHeaders(spaHeaders())->postJson(route('api.auth.register'), [
        'name' => 'New Resident',
        'email' => 'resident@example.org',
        'password' => 'Secret!Passw0rd-2026',
        'password_confirmation' => 'Secret!Passw0rd-2026',
        'municipality_id' => $municipality->id,
        'barangay_id' => $barangay->id,
    ])->assertCreated();

    $resident = User::query()->where('email', 'resident@example.org')->sole();
    // New residents confirm their email address before reporting.
    $resident->markEmailAsVerified();

    $this->actingAs($resident)->postJson(route('api.reports.store'), [
        'municipality_id' => $municipality->id,
        'barangay_id' => $barangay->id,
        'concern_category_id' => $category->id,
        'description' => 'Garbage dumped beside the national highway.',
        'latitude' => 12.861,
        'longitude' => 121.459,
        'location_source' => 'manual',
        'accuracy_confirmed' => true,
    ])->assertCreated();

    expect(EnvironmentalConcern::query()->where('municipality_id', $municipality->id)->count())->toBe(1);
});

it('rejects a duplicate municipality name in the same province', function () {
    Municipality::factory()->inDistrict($this->district)->create(['name' => 'Bansud']);

    $this->actingAs($this->systemAdmin)->postJson(route('api.admin.municipalities.store'), onboardingPayload())
        ->assertUnprocessable()
        ->assertJsonValidationErrors(['name']);
});

it('rejects a district from another province', function () {
    $foreignDistrict = District::factory()->create(['province_id' => Province::factory()]);

    $this->actingAs($this->systemAdmin)->postJson(route('api.admin.municipalities.store'), onboardingPayload(['district_id' => $foreignDistrict->id]))
        ->assertUnprocessable()
        ->assertJsonValidationErrors(['district_id']);
});

it('returns 403 to MENRO administrators', function () {
    ['office' => $office] = createTenant();
    $menroAdmin = User::factory()->menroAdmin($office)->create();

    $this->actingAs($menroAdmin)->postJson(route('api.admin.municipalities.store'), onboardingPayload())->assertForbidden();
    $this->actingAs($menroAdmin)->getJson(route('api.admin.municipalities.index'))->assertForbidden();
});

it('deactivates a municipality without deleting its reports', function () {
    ['municipality' => $municipality] = createTenant();
    EnvironmentalConcern::factory()->inMunicipality($municipality)->count(2)->create();

    $this->actingAs($this->systemAdmin)->putJson(route('api.admin.municipalities.update', $municipality), [
        ...onboardingPayload(['name' => $municipality->name, 'province_id' => $municipality->province_id, 'district_id' => null]),
        'is_active' => false,
    ])->assertOk()->assertJsonPath('data.is_active', false);

    expect(EnvironmentalConcern::query()->where('municipality_id', $municipality->id)->count())->toBe(2);
    $this->getJson(route('api.municipalities.index'))->assertJsonCount(0, 'data');
});

describe('boundary', function () {
    it('stores a normalized boundary with its verification flag', function () {
        ['municipality' => $municipality] = createTenant();

        $this->actingAs($this->systemAdmin)->postJson(route('api.admin.municipalities.boundary.update', $municipality), [
            'geojson' => json_encode(['type' => 'Polygon', 'coordinates' => [[[121.4, 12.9], [121.5, 12.9], [121.5, 13.0], [121.4, 12.9]]]]),
            'source' => 'Illustrative outline for demonstration',
            'verified' => false,
        ])->assertOk()
            ->assertJsonPath('data.has_boundary', true)
            ->assertJsonPath('data.boundary_verified', false);

        expect(json_decode((string) $municipality->fresh()->boundary_geojson, true)['type'])->toBe('FeatureCollection');
    });

    it('rejects geometry that is not a polygon', function () {
        ['municipality' => $municipality] = createTenant();

        $this->actingAs($this->systemAdmin)->postJson(route('api.admin.municipalities.boundary.update', $municipality), [
            'geojson' => json_encode(['type' => 'Point', 'coordinates' => [121.4, 12.9]]),
            'source' => 'Test',
            'verified' => false,
        ])->assertUnprocessable()->assertJsonValidationErrors(['geojson' => 'The boundary must contain at least one Polygon or MultiPolygon geometry.']);
    });

    it('rejects malformed JSON', function () {
        ['municipality' => $municipality] = createTenant();

        $this->actingAs($this->systemAdmin)->postJson(route('api.admin.municipalities.boundary.update', $municipality), [
            'geojson' => '{not json',
            'source' => 'Test',
            'verified' => false,
        ])->assertUnprocessable()->assertJsonValidationErrors(['geojson' => 'The boundary is not valid JSON.']);
    });
});

describe('barangays', function () {
    it('lets a MENRO administrator add barangays to their municipality only', function () {
        ['municipality' => $municipality, 'office' => $office] = createTenant();
        ['municipality' => $foreign] = createTenant();
        $menroAdmin = User::factory()->menroAdmin($office)->create();

        $this->actingAs($menroAdmin)->postJson(route('api.admin.barangays.store', $municipality), ['names' => ['Maligaya', 'Agos']])
            ->assertCreated()
            ->assertJsonPath('meta.created', 2);
        $this->actingAs($menroAdmin)->postJson(route('api.admin.barangays.store', $foreign), ['names' => ['Intruder']])
            ->assertForbidden();
    });

    it('deactivates a barangay instead of deleting it', function () {
        ['municipality' => $municipality, 'office' => $office, 'barangay' => $barangay] = createTenant();
        $menroAdmin = User::factory()->menroAdmin($office)->create();

        $this->actingAs($menroAdmin)->putJson(route('api.admin.barangays.update', $barangay), [
            'name' => $barangay->name,
            'is_active' => false,
        ])->assertOk()->assertJsonPath('data.is_active', false);

        $this->getJson(route('api.municipalities.barangays', $municipality))->assertJsonCount(0, 'data');
    });
});
