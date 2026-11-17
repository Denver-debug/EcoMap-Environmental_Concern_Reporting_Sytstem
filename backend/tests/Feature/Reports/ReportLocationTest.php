<?php

use App\Enums\ConcernStatus;
use App\Enums\LocationSource;
use App\Models\ConcernCategory;
use App\Models\EnvironmentalConcern;
use App\Models\User;
use App\Services\SystemSettings;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;

beforeEach(function () {
    Storage::fake('local');

    ['municipality' => $this->municipality, 'office' => $this->office, 'barangay' => $this->barangay] = createTenant();
    $this->category = ConcernCategory::factory()->create();
    $this->reporter = User::factory()->community($this->municipality)->create();
});

function locationPayload(array $overrides = []): array
{
    return [
        'municipality_id' => test()->municipality->id,
        'concern_category_id' => test()->category->id,
        'description' => 'Burning of mixed plastic waste beside the river bank every evening.',
        'latitude' => 12.9731,
        'longitude' => 121.4790,
        'location_source' => 'gps',
        'accuracy_confirmed' => true,
        ...$overrides,
    ];
}

it('stores the GPS accuracy and readable address of an unmoved device fix', function () {
    $this->actingAs($this->reporter)
        ->postJson(route('api.reports.store'), locationPayload([
            'location_accuracy_m' => 12.6,
            'location_address' => 'Poblacion, Gloria, Oriental Mindoro',
        ]))
        ->assertCreated()
        ->assertJsonPath('data.location_source', 'gps')
        ->assertJsonPath('data.location_accuracy_m', 13)
        ->assertJsonPath('data.location_address', 'Poblacion, Gloria, Oriental Mindoro');

    $concern = EnvironmentalConcern::query()->sole();
    expect($concern->location_accuracy_m)->toBe(13)
        ->and($concern->latitude)->toBe('12.9731000');
});

it('discards accuracy once the reporter moves the pin away from the device location', function (string $source, string $label) {
    $this->actingAs($this->reporter)
        ->postJson(route('api.reports.store'), locationPayload(['location_source' => $source, 'location_accuracy_m' => 30]))
        ->assertCreated()
        ->assertJsonPath('data.location_source', $source)
        ->assertJsonPath('data.location_source_label', $label)
        ->assertJsonPath('data.location_accuracy_m', null);
})->with([
    'adjusted GPS fix' => ['adjusted', 'Device location, adjusted on map'],
    'manual pin' => ['manual', 'Placed on map'],
]);

it('rejects invalid or incomplete coordinates', function (array $overrides, string $field) {
    $this->actingAs($this->reporter)
        ->postJson(route('api.reports.store'), locationPayload($overrides))
        ->assertUnprocessable()
        ->assertJsonValidationErrors([$field]);

    expect(EnvironmentalConcern::query()->count())->toBe(0);
})->with([
    'latitude out of range' => [['latitude' => 91], 'latitude'],
    'longitude out of range' => [['longitude' => -181], 'longitude'],
    'missing longitude' => [['longitude' => null], 'longitude'],
    'non-numeric latitude' => [['latitude' => 'north'], 'latitude'],
    'unknown capture method' => [['location_source' => 'wifi'], 'location_source'],
    'negative accuracy' => [['location_accuracy_m' => -5], 'location_accuracy_m'],
]);

it('never lets a submitted location be changed', function () {
    $concern = EnvironmentalConcern::factory()->inMunicipality($this->municipality)->reportedBy($this->reporter)->create();

    expect(fn () => $concern->update(['latitude' => 12.5]))->toThrow(LogicException::class)
        ->and(fn () => $concern->forceFill(['location_source' => LocationSource::Gps])->save())->toThrow(LogicException::class);

    // Other fields still update normally.
    $concern = $concern->fresh();
    $concern->forceFill(['priority' => 'high'])->save();
    expect($concern->fresh()->priority->value)->toBe('high');
});

it('ignores coordinates sent with a MENRO priority change', function () {
    $admin = User::factory()->menroAdmin($this->office)->create();
    $concern = EnvironmentalConcern::factory()->inMunicipality($this->municipality)->create(['latitude' => 12.9700, 'longitude' => 121.4700]);

    $this->actingAs($admin)
        ->patchJson(route('api.menro.concerns.update', $concern), ['priority' => 'high', 'latitude' => 10.0, 'longitude' => 120.0])
        ->assertOk();

    expect($concern->fresh()->latitude)->toBe('12.9700000');
});

it('applies the administrator\'s report submission rules', function () {
    $admin = User::factory()->systemAdmin()->create();
    app(SystemSettings::class)->update([
        'reports.require_photo' => true,
        'reports.max_photos' => 1,
        'reports.min_description_length' => 40,
    ], $admin);

    $this->actingAs($this->reporter)
        ->postJson(route('api.reports.store'), locationPayload(['description' => 'Smoke near the river bank.']))
        ->assertUnprocessable()
        ->assertJsonValidationErrors([
            'description' => 'Describe the concern in at least 40 characters so MENRO can verify it.',
            'photos' => 'Attach at least one photo of the concern.',
        ]);

    $this->actingAs($this->reporter)
        ->postJson(route('api.reports.store'), locationPayload([
            'photos' => [UploadedFile::fake()->image('a.jpg'), UploadedFile::fake()->image('b.jpg')],
        ]))
        ->assertJsonValidationErrors(['photos' => 'Attach up to 1 photos.']);
});

it('keeps MENRO evidence limits at the server configuration', function () {
    $admin = User::factory()->systemAdmin()->create();
    app(SystemSettings::class)->update(['reports.max_photos' => 1], $admin);

    $menroAdmin = User::factory()->menroAdmin($this->office)->create();
    $concern = EnvironmentalConcern::factory()->inMunicipality($this->municipality)->withStatus(ConcernStatus::Assigned)->create();

    $this->actingAs($menroAdmin)
        ->post(route('api.menro.concerns.responses.store', $concern), [
            'notes' => 'Team cleared the site and bagged the waste.',
            'visibility' => 'public',
            'photos' => [UploadedFile::fake()->image('a.jpg'), UploadedFile::fake()->image('b.jpg')],
        ], ['Accept' => 'application/json'])
        ->assertCreated();
});

it('offers navigation only to the municipality\'s administrators and the current assignee', function () {
    $menroAdmin = User::factory()->menroAdmin($this->office)->create();
    $concern = EnvironmentalConcern::factory()->inMunicipality($this->municipality)->reportedBy($this->reporter)->create();

    $this->actingAs($menroAdmin)->getJson(route('api.menro.concerns.show', $concern))
        ->assertJsonPath('data.permissions.can_navigate', true);

    $this->actingAs($this->reporter)->getJson(route('api.reports.show', $concern))
        ->assertJsonPath('data.permissions.can_navigate', false);
});
