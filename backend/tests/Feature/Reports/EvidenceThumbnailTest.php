<?php

use App\Enums\EvidencePurpose;
use App\Models\ConcernCategory;
use App\Models\ConcernEvidence;
use App\Models\EnvironmentalConcern;
use App\Models\User;
use App\Services\EvidenceStorage;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;

beforeEach(function () {
    Storage::fake('local');

    ['municipality' => $this->municipality, 'office' => $this->office, 'barangay' => $this->barangay] = createTenant();
    ['office' => $this->foreignOffice] = createTenant();
    $this->category = ConcernCategory::factory()->create();
    $this->reporter = User::factory()->community($this->municipality)->create();
});

function submitReportWithPhoto(int $width = 2000, int $height = 1500): EnvironmentalConcern
{
    test()->actingAs(test()->reporter)->postJson(route('api.reports.store'), [
        'municipality_id' => test()->municipality->id,
        'barangay_id' => test()->barangay->id,
        'concern_category_id' => test()->category->id,
        'description' => 'Burned plastic waste is piled beside the creek near the chapel.',
        'latitude' => 12.9731,
        'longitude' => 121.4790,
        'location_source' => 'manual',
        'accuracy_confirmed' => true,
        'photos' => [UploadedFile::fake()->image('creek.jpg', $width, $height)],
    ])->assertCreated();

    return EnvironmentalConcern::query()->sole();
}

function legacyEvidence(EnvironmentalConcern $concern, string $contents, string $mime = 'image/png'): ConcernEvidence
{
    $path = "evidence/{$concern->municipality_id}/{$concern->id}/".uniqid().'.png';
    Storage::disk('local')->put($path, $contents);

    return ConcernEvidence::query()->create([
        'environmental_concern_id' => $concern->id,
        'uploaded_by_id' => $concern->reporter_id,
        'purpose' => EvidencePurpose::Report,
        'disk' => 'local',
        'path' => $path,
        'mime_type' => $mime,
        'size_bytes' => strlen($contents),
    ]);
}

it('stores a small JPEG preview next to each uploaded photo', function () {
    $evidence = submitReportWithPhoto()->evidence()->sole();
    $preview = EvidenceStorage::thumbnailPath($evidence->path);

    Storage::disk('local')->assertExists($preview);
    $size = getimagesizefromstring(Storage::disk('local')->get($preview));

    expect($size[0])->toBe(480)
        ->and($size[1])->toBe(360)
        ->and($size['mime'])->toBe('image/jpeg');
});

it('gives lists a preview URL and keeps the full-size URL for the photo viewer', function () {
    $concern = submitReportWithPhoto();
    $evidence = $concern->evidence()->sole();

    $this->actingAs($this->reporter)->getJson(route('api.reports.index'))
        ->assertOk()
        ->assertJsonPath('data.0.cover_photo_url', '/api/evidence/'.$evidence->id)
        ->assertJsonPath('data.0.cover_thumbnail_url', '/api/evidence/'.$evidence->id.'?size=thumb');

    $this->actingAs($this->reporter)->getJson(route('api.reports.show', $concern))
        ->assertOk()
        ->assertJsonPath('data.evidence.0.url', '/api/evidence/'.$evidence->id)
        ->assertJsonPath('data.evidence.0.thumbnail_url', '/api/evidence/'.$evidence->id.'?size=thumb');
});

it('serves the preview only to viewers who may see the photo', function () {
    $evidence = submitReportWithPhoto()->evidence()->sole();
    $url = route('api.evidence.show', ['evidence' => $evidence, 'size' => 'thumb']);

    $response = $this->actingAs($this->reporter)->get($url)
        ->assertOk()
        ->assertHeader('Content-Type', 'image/jpeg');
    expect(getimagesizefromstring($response->streamedContent())[0])->toBe(480);

    $this->actingAs(User::factory()->menroAdmin($this->office)->create())->get($url)->assertOk();
    $this->actingAs(User::factory()->community($this->municipality)->create())->get($url)->assertNotFound();
    $this->actingAs(User::factory()->menroAdmin($this->foreignOffice)->create())->get($url)->assertNotFound();
});

it('creates the preview on first request for photos stored before previews existed', function () {
    $concern = EnvironmentalConcern::factory()->inMunicipality($this->municipality)->reportedBy($this->reporter)->create();
    $evidence = legacyEvidence($concern, UploadedFile::fake()->image('legacy.png', 1600, 800)->getContent());

    $response = $this->actingAs($this->reporter)->get(route('api.evidence.show', ['evidence' => $evidence, 'size' => 'thumb']))
        ->assertOk()
        ->assertHeader('Content-Type', 'image/jpeg');

    expect(getimagesizefromstring($response->streamedContent())[0])->toBe(480);
    Storage::disk('local')->assertExists(EvidenceStorage::thumbnailPath($evidence->path));
});

it('falls back to the original file when no preview can be made', function () {
    $concern = EnvironmentalConcern::factory()->inMunicipality($this->municipality)->reportedBy($this->reporter)->create();
    $evidence = legacyEvidence($concern, 'not-an-image', 'image/jpeg');

    $response = $this->actingAs($this->reporter)->get(route('api.evidence.show', ['evidence' => $evidence, 'size' => 'thumb']))
        ->assertOk()
        ->assertHeader('Content-Type', 'image/jpeg');

    expect($response->streamedContent())->toBe('not-an-image');
    Storage::disk('local')->assertMissing(EvidenceStorage::thumbnailPath($evidence->path));
});
