<?php

use App\Enums\ConcernStatus;
use App\Enums\EvidencePurpose;
use App\Enums\ResponseVisibility;
use App\Models\ConcernCategory;
use App\Models\ConcernEvidence;
use App\Models\ConcernResponse;
use App\Models\EnvironmentalConcern;
use App\Models\User;
use Illuminate\Support\Facades\Storage;

beforeEach(function () {
    Storage::fake('local');

    ['municipality' => $this->municipality, 'office' => $this->office] = createTenant();
    ['office' => $this->foreignOffice] = createTenant();
    $this->reporter = User::factory()->community($this->municipality)->create();
    $this->concern = EnvironmentalConcern::factory()
        ->inMunicipality($this->municipality)
        ->reportedBy($this->reporter)
        ->create(['concern_category_id' => ConcernCategory::factory()]);
});

function storeEvidence(EnvironmentalConcern $concern, EvidencePurpose $purpose, ?ConcernResponse $response = null): ConcernEvidence
{
    $path = "evidence/{$concern->municipality_id}/{$concern->id}/".uniqid().'.jpg';
    Storage::disk('local')->put($path, 'image-bytes');

    return ConcernEvidence::query()->create([
        'environmental_concern_id' => $concern->id,
        'uploaded_by_id' => $concern->reporter_id,
        'concern_response_id' => $response?->id,
        'purpose' => $purpose,
        'disk' => 'local',
        'path' => $path,
        'mime_type' => 'image/jpeg',
        'size_bytes' => 11,
    ]);
}

it('lists only the signed-in user\'s reports', function () {
    EnvironmentalConcern::factory()->inMunicipality($this->municipality)->create();

    $this->actingAs($this->reporter)->getJson(route('api.reports.index'))
        ->assertOk()
        ->assertJsonCount(1, 'data')
        ->assertJsonPath('data.0.id', $this->concern->id);
});

it('filters the user\'s reports by status', function () {
    EnvironmentalConcern::factory()->inMunicipality($this->municipality)->reportedBy($this->reporter)->withStatus(ConcernStatus::Resolved)->create();

    $this->actingAs($this->reporter)->getJson(route('api.reports.index', ['status' => 'resolved']))
        ->assertOk()
        ->assertJsonCount(1, 'data')
        ->assertJsonPath('data.0.status.value', 'resolved');
});

it('counts each report once in the dashboard summary', function () {
    EnvironmentalConcern::factory()->inMunicipality($this->municipality)->reportedBy($this->reporter)->withStatus(ConcernStatus::Resolved)->create();
    EnvironmentalConcern::factory()->inMunicipality($this->municipality)->reportedBy($this->reporter)->withStatus(ConcernStatus::Assigned)->create();

    $this->actingAs($this->reporter)->getJson(route('api.reports.summary'))
        ->assertOk()
        ->assertExactJson(['data' => ['total' => 3, 'in_review' => 1, 'in_response' => 1, 'resolved' => 1, 'not_accepted' => 0]]);
});

it('shows a report to its reporter without internal fields', function () {
    $this->actingAs($this->reporter)->getJson(route('api.reports.show', $this->concern))
        ->assertOk()
        ->assertJsonPath('data.reference', $this->concern->reference)
        ->assertJsonPath('data.reporter', null)
        ->assertJsonPath('data.current_assignment', null)
        ->assertJsonPath('data.permissions.can_manage', false);
});

it('returns 404 for another community member\'s report', function () {
    $neighbour = User::factory()->community($this->municipality)->create();

    $this->actingAs($neighbour)->getJson(route('api.reports.show', $this->concern))->assertNotFound();
});

it('returns 404 for a report in another municipality to a MENRO administrator', function () {
    $foreignAdmin = User::factory()->menroAdmin($this->foreignOffice)->create();

    $this->actingAs($foreignAdmin)->getJson(route('api.menro.concerns.show', $this->concern))->assertNotFound();
    $this->actingAs($foreignAdmin)->postJson(route('api.menro.concerns.transitions.store', $this->concern), ['status' => 'under_verification'])->assertNotFound();
});

it('shows reporter contact details only to the municipality administrator', function () {
    $admin = User::factory()->menroAdmin($this->office)->create();

    $this->actingAs($admin)->getJson(route('api.menro.concerns.show', $this->concern))
        ->assertOk()
        ->assertJsonPath('data.reporter.email', $this->reporter->email);
});

it('shows the reporter\'s record in this municipality to administrators only', function () {
    $mine = fn (ConcernStatus $status, int $count) => EnvironmentalConcern::factory()->count($count)
        ->inMunicipality($this->municipality)->reportedBy($this->reporter)->withStatus($status)
        ->create(['concern_category_id' => $this->concern->concern_category_id]);
    $mine(ConcernStatus::Verified, 2);
    $mine(ConcernStatus::Resolved, 1);
    $mine(ConcernStatus::Rejected, 1);
    $mine(ConcernStatus::Duplicate, 1);
    // Reports elsewhere are not this office's business.
    EnvironmentalConcern::factory()->reportedBy($this->reporter)->withStatus(ConcernStatus::Rejected)->create();

    $admin = User::factory()->menroAdmin($this->office)->create();
    $this->actingAs($admin)->getJson(route('api.menro.concerns.show', $this->concern))
        ->assertOk()
        ->assertJsonPath('data.reporter.history', ['total' => 5, 'verified' => 3, 'rejected' => 1, 'duplicate' => 1, 'pending' => 0]);

    $staff = User::factory()->menroStaff($this->office)->create();
    $this->concern->forceFill(['assigned_to_id' => $staff->id, 'status' => ConcernStatus::Assigned])->save();
    $this->actingAs($staff)->getJson(route('api.menro.concerns.show', $this->concern))
        ->assertOk()
        ->assertJsonPath('data.reporter.history', null);

    $this->actingAs($this->reporter)->getJson(route('api.reports.show', $this->concern))
        ->assertOk()
        ->assertJsonPath('data.reporter', null);
});

describe('evidence', function () {
    it('streams the reporter\'s own photo', function () {
        $evidence = storeEvidence($this->concern, EvidencePurpose::Report);

        $this->actingAs($this->reporter)->get(route('api.evidence.show', $evidence))
            ->assertOk()
            ->assertHeader('Content-Type', 'image/jpeg');
    });

    it('returns 404 for evidence of another user\'s report', function () {
        $evidence = storeEvidence($this->concern, EvidencePurpose::Report);
        $neighbour = User::factory()->community($this->municipality)->create();

        $this->actingAs($neighbour)->get(route('api.evidence.show', $evidence))->assertNotFound();
    });

    it('returns 404 for evidence to a MENRO administrator of another municipality', function () {
        $evidence = storeEvidence($this->concern, EvidencePurpose::Report);
        $foreignAdmin = User::factory()->menroAdmin($this->foreignOffice)->create();

        $this->actingAs($foreignAdmin)->get(route('api.evidence.show', $evidence))->assertNotFound();
    });

    it('hides internal response photos from the reporter', function () {
        $staff = User::factory()->menroStaff($this->office)->create();
        $internal = ConcernResponse::query()->create([
            'environmental_concern_id' => $this->concern->id,
            'responder_id' => $staff->id,
            'notes' => 'Internal site inspection',
            'visibility' => ResponseVisibility::Internal,
            'responded_at' => now(),
        ]);
        $public = ConcernResponse::query()->create([
            'environmental_concern_id' => $this->concern->id,
            'responder_id' => $staff->id,
            'notes' => 'Cleanup scheduled',
            'visibility' => ResponseVisibility::Public,
            'responded_at' => now(),
        ]);
        $internalPhoto = storeEvidence($this->concern, EvidencePurpose::Response, $internal);
        $publicPhoto = storeEvidence($this->concern, EvidencePurpose::Response, $public);

        $this->actingAs($this->reporter)->get(route('api.evidence.show', $internalPhoto))->assertNotFound();
        $this->actingAs($this->reporter)->get(route('api.evidence.show', $publicPhoto))->assertOk();

        $this->actingAs($this->reporter)->getJson(route('api.reports.show', $this->concern))
            ->assertOk()
            ->assertJsonCount(1, 'data.responses')
            ->assertJsonPath('data.responses.0.notes', 'Cleanup scheduled')
            ->assertJsonCount(1, 'data.evidence');
    });
});
