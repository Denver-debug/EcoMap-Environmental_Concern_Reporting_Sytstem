<?php

use App\Enums\ConcernStatus;
use App\Models\ActivityLog;
use App\Models\Barangay;
use App\Models\ConcernCategory;
use App\Models\EcoPointTransaction;
use App\Models\EnvironmentalConcern;
use App\Models\User;
use App\Notifications\ConcernSubmittedForReview;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Storage;

beforeEach(function () {
    Storage::fake('local');

    ['municipality' => $this->municipality, 'office' => $this->office, 'barangay' => $this->barangay] = createTenant();
    $this->category = ConcernCategory::factory()->create(['name' => 'Illegal Dumping']);
    $this->reporter = User::factory()->community($this->municipality)->create();
});

function reportPayload(array $overrides = []): array
{
    return [
        'municipality_id' => test()->municipality->id,
        'barangay_id' => test()->barangay->id,
        'concern_category_id' => test()->category->id,
        'description' => 'Mixed household waste is blocking the roadside drainage near the barangay road.',
        'location_description' => 'Roadside drainage',
        'latitude' => 12.9731,
        'longitude' => 121.4790,
        'location_source' => 'manual',
        'accuracy_confirmed' => true,
        ...$overrides,
    ];
}

it('creates a submitted report with private evidence and history', function () {
    Notification::fake();
    $admin = User::factory()->menroAdmin($this->office)->create();

    $response = $this->actingAs($this->reporter)->postJson(route('api.reports.store'), reportPayload([
        'photos' => [UploadedFile::fake()->image('dumping.jpg', 1200, 900)],
    ]));

    $response->assertCreated()
        ->assertJsonPath('data.status.value', 'submitted')
        ->assertJsonPath('data.points_awarded', 0)
        ->assertJsonCount(1, 'data.evidence')
        ->assertJsonCount(1, 'data.timeline');

    $concern = EnvironmentalConcern::query()->sole();
    expect($concern->reference)->toBe(sprintf('ECO-%s-%06d', now()->format('Y'), $concern->id))
        ->and($concern->status)->toBe(ConcernStatus::Submitted)
        ->and($concern->reporter_id)->toBe($this->reporter->id);

    $evidence = $concern->evidence()->sole();
    Storage::disk('local')->assertExists($evidence->path);
    expect($evidence->path)->toStartWith("evidence/{$this->municipality->id}/{$concern->id}/")
        ->and($response->json('data.evidence.0.url'))->toBe('/api/evidence/'.$evidence->id)
        ->and($response->json('data.evidence.0'))->not->toHaveKey('path');

    Notification::assertSentTo($admin, ConcernSubmittedForReview::class);
    expect(ActivityLog::query()->where('action', 'concern.submitted')->exists())->toBeTrue();
});

it('awards no points for submission alone', function () {
    $this->actingAs($this->reporter)->postJson(route('api.reports.store'), reportPayload())->assertCreated();

    expect(EcoPointTransaction::query()->count())->toBe(0);
});

it('ignores status and reporter fields sent by the client', function () {
    $other = User::factory()->create();

    $this->actingAs($this->reporter)->postJson(route('api.reports.store'), reportPayload([
        'status' => 'resolved',
        'reporter_id' => $other->id,
        'priority' => 'high',
    ]))->assertCreated();

    $concern = EnvironmentalConcern::query()->sole();
    expect($concern->status)->toBe(ConcernStatus::Submitted)
        ->and($concern->reporter_id)->toBe($this->reporter->id)
        ->and($concern->priority->value)->toBe('normal');
});

it('requires the core report fields', function () {
    $this->actingAs($this->reporter)->postJson(route('api.reports.store'), [])
        ->assertUnprocessable()
        ->assertJsonValidationErrors([
            'municipality_id',
            'concern_category_id' => 'Choose a concern category.',
            'description',
            'latitude' => 'Set the location on the map or use your device location.',
            'location_source',
            'accuracy_confirmed' => 'Confirm that the report is accurate before submitting.',
        ]);
});

it('rejects a barangay from another municipality', function () {
    $this->actingAs($this->reporter)
        ->postJson(route('api.reports.store'), reportPayload(['barangay_id' => Barangay::factory()->create()->id]))
        ->assertUnprocessable()
        ->assertJsonValidationErrors(['barangay_id' => 'Choose a barangay within the selected municipality.']);
});

it('rejects a location far outside the municipality coverage', function () {
    $this->actingAs($this->reporter)
        ->postJson(route('api.reports.store'), reportPayload(['latitude' => 14.5995, 'longitude' => 120.9842]))
        ->assertUnprocessable()
        ->assertJsonValidationErrors(['latitude' => "The selected location is outside the {$this->municipality->name} coverage area."]);
});

it('checks the location against a configured boundary', function () {
    $this->municipality->forceFill(['boundary_geojson' => json_encode([
        'type' => 'Polygon',
        'coordinates' => [[[121.40, 12.90], [121.55, 12.90], [121.55, 13.05], [121.40, 13.05], [121.40, 12.90]]],
    ])])->save();

    $this->actingAs($this->reporter)
        ->postJson(route('api.reports.store'), reportPayload(['latitude' => 12.95, 'longitude' => 121.60]))
        ->assertUnprocessable()
        ->assertJsonValidationErrors(['latitude']);

    $this->actingAs($this->reporter)
        ->postJson(route('api.reports.store'), reportPayload(['latitude' => 12.95, 'longitude' => 121.45]))
        ->assertCreated();
});

it('rejects files that are not photos', function () {
    $this->actingAs($this->reporter)
        ->postJson(route('api.reports.store'), reportPayload([
            'photos' => [UploadedFile::fake()->create('notes.pdf', 20, 'application/pdf')],
        ]))
        ->assertUnprocessable()
        ->assertJsonValidationErrors(['photos.0' => 'Each attachment must be a photo.']);
});

it('rejects more than five photos', function () {
    $this->actingAs($this->reporter)
        ->postJson(route('api.reports.store'), reportPayload([
            'photos' => array_map(fn ($i) => UploadedFile::fake()->image("photo{$i}.jpg"), range(1, 6)),
        ]))
        ->assertUnprocessable()
        ->assertJsonValidationErrors(['photos' => 'Attach up to 5 photos.']);
});

it('rejects photos larger than five megabytes', function () {
    $this->actingAs($this->reporter)
        ->postJson(route('api.reports.store'), reportPayload([
            'photos' => [UploadedFile::fake()->image('large.jpg')->size(6000)],
        ]))
        ->assertUnprocessable()
        ->assertJsonValidationErrors(['photos.0' => 'Each photo must be 5 MB or smaller.']);
});

it('refuses photos with too many pixels before decoding them', function () {
    // 0.5 megapixels stands in for a crafted image that is small on disk but huge in memory.
    config(['ecomap.evidence.max_megapixels' => 0.5]);

    $this->actingAs($this->reporter)
        ->postJson(route('api.reports.store'), reportPayload([
            'photos' => [UploadedFile::fake()->image('wide.png', 1000, 600)],
        ]))
        ->assertUnprocessable()
        ->assertJsonValidationErrors(['photos' => 'One of the photos is too large in pixel size. Use a smaller photo.']);

    expect(EnvironmentalConcern::query()->count())->toBe(0)
        ->and(Storage::disk('local')->allFiles())->toBe([]);
});

it('returns 401 when submitting without signing in', function () {
    $this->postJson(route('api.reports.store'), reportPayload())->assertUnauthorized();
});
