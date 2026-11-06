<?php

use App\Enums\ConcernPriority;
use App\Enums\ConcernStatus;
use App\Models\ConcernCategory;
use App\Models\ConcernStatusHistory;
use App\Models\EcoPointTransaction;
use App\Models\EnvironmentalConcern;
use App\Models\Resolution;
use App\Models\User;
use App\Notifications\ConcernAssigned;
use App\Notifications\ConcernStatusUpdated;
use App\Services\ConcernWorkflowService;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Storage;

beforeEach(function () {
    Storage::fake('local');

    ['municipality' => $this->municipality, 'office' => $this->office] = createTenant();
    ['municipality' => $this->foreignMunicipality, 'office' => $this->foreignOffice] = createTenant();

    $this->admin = User::factory()->menroAdmin($this->office)->create();
    $this->staff = User::factory()->menroStaff($this->office)->create();
    $this->reporter = User::factory()->community($this->municipality)->create();
    $this->category = ConcernCategory::factory()->create();

    $this->concern = app(ConcernWorkflowService::class)->submit($this->reporter, [
        'municipality_id' => $this->municipality->id,
        'concern_category_id' => $this->category->id,
        'description' => 'Burning of mixed waste beside the creek every evening.',
        'latitude' => 12.97,
        'longitude' => 121.47,
    ]);
});

function transition(User $actor, EnvironmentalConcern $concern, array $payload)
{
    return test()->actingAs($actor)->postJson(route('api.menro.concerns.transitions.store', $concern), $payload);
}

function moveTo(EnvironmentalConcern $concern, ConcernStatus $status): EnvironmentalConcern
{
    $workflow = app(ConcernWorkflowService::class);
    $admin = test()->admin;

    $steps = [
        ConcernStatus::UnderVerification->value => fn () => $workflow->transition($concern, ConcernStatus::UnderVerification, $admin),
        ConcernStatus::Verified->value => fn () => $workflow->transition($concern, ConcernStatus::Verified, $admin),
        ConcernStatus::Assigned->value => fn () => $workflow->assign($concern, test()->staff, $admin),
        ConcernStatus::InProgress->value => fn () => $workflow->transition($concern, ConcernStatus::InProgress, test()->staff),
        ConcernStatus::Resolved->value => fn () => $workflow->resolve($concern, test()->staff, 'Waste removed and site cleared.', [UploadedFile::fake()->image('done.jpg')]),
    ];

    foreach ($steps as $value => $step) {
        $step();

        if ($value === $status->value) {
            break;
        }
    }

    return $concern->fresh();
}

it('runs a report from submission to resolution with a complete history', function () {
    Notification::fake();

    transition($this->admin, $this->concern, ['status' => 'under_verification'])->assertOk()
        ->assertJsonPath('data.status.value', 'under_verification');
    transition($this->admin, $this->concern, ['status' => 'verified', 'internal_note' => 'Site photo matches'])->assertOk()
        ->assertJsonPath('data.status.value', 'verified');

    $this->actingAs($this->admin)->postJson(route('api.menro.concerns.assignments.store', $this->concern), [
        'assigned_to_id' => $this->staff->id,
        'target_date' => now()->addDay()->toDateString(),
    ])->assertOk()->assertJsonPath('data.status.value', 'assigned')
        ->assertJsonPath('data.current_assignment.assignee.id', $this->staff->id);

    $this->actingAs($this->staff)->postJson(route('api.menro.concerns.responses.store', $this->concern), [
        'notes' => 'Site inspected; collection coordinated with barangay.',
        'visibility' => 'public',
        'start_work' => true,
    ])->assertCreated()->assertJsonPath('data.status.value', 'in_progress');

    $this->actingAs($this->staff)->post(route('api.menro.concerns.resolution.store', $this->concern), [
        'description' => 'Burn pile extinguished and waste collected for disposal.',
        'evidence_confirmed' => '1',
        'location_confirmed' => '1',
        'photos' => [UploadedFile::fake()->image('cleared.jpg')],
    ], ['Accept' => 'application/json'])->assertCreated()->assertJsonPath('data.status.value', 'resolved');

    $concern = $this->concern->fresh();
    expect($concern->status)->toBe(ConcernStatus::Resolved)
        ->and($concern->verified_at)->not->toBeNull()
        ->and($concern->resolved_at)->not->toBeNull()
        ->and($concern->assigned_to_id)->toBe($this->staff->id);

    expect(ConcernStatusHistory::query()->where('environmental_concern_id', $concern->id)->orderBy('id')->pluck('to_status')->map->value->all())
        ->toBe(['submitted', 'under_verification', 'verified', 'assigned', 'in_progress', 'resolved']);

    Notification::assertSentTo($this->staff, ConcernAssigned::class);
    Notification::assertSentToTimes($this->reporter, ConcernStatusUpdated::class, 5);
});

it('rejects a transition the workflow does not allow', function () {
    transition($this->admin, $this->concern, ['status' => 'verified'])
        ->assertUnprocessable()
        ->assertJsonValidationErrors(['status' => 'A report that is Submitted cannot move to Verified.']);

    expect($this->concern->fresh()->status)->toBe(ConcernStatus::Submitted);
});

it('requires a reason to reject a report', function () {
    transition($this->admin, $this->concern, ['status' => 'rejected'])
        ->assertUnprocessable()
        ->assertJsonValidationErrors(['note' => 'Give the reporter a reason for rejecting the report.']);
});

it('rejects a report and tells the reporter why', function () {
    Notification::fake();

    transition($this->admin, $this->concern, ['status' => 'rejected', 'note' => 'The photo shows a private compost pit.'])
        ->assertOk()
        ->assertJsonPath('data.status.value', 'rejected');

    Notification::assertSentTo($this->reporter, ConcernStatusUpdated::class,
        fn (ConcernStatusUpdated $notification) => str_contains($notification->toArray($this->reporter)['body'], 'private compost pit'));
});

it('links a duplicate to an original from the same municipality only', function () {
    $foreignOriginal = EnvironmentalConcern::factory()->inMunicipality($this->foreignMunicipality)->create();
    $original = EnvironmentalConcern::factory()->inMunicipality($this->municipality)->withStatus(ConcernStatus::Verified)->create();

    transition($this->admin, $this->concern, ['status' => 'duplicate', 'duplicate_of_id' => $foreignOriginal->id])
        ->assertUnprocessable()
        ->assertJsonValidationErrors(['duplicate_of_id']);

    transition($this->admin, $this->concern, ['status' => 'duplicate', 'duplicate_of_id' => $original->id])
        ->assertOk()
        ->assertJsonPath('data.duplicate_of.id', $original->id);
});

it('assigns only active personnel of the same office', function (string $who) {
    moveTo($this->concern, ConcernStatus::Verified);
    $candidate = match ($who) {
        'foreign staff' => User::factory()->menroStaff($this->foreignOffice)->create(),
        'community member' => User::factory()->community($this->municipality)->create(),
        'suspended staff' => User::factory()->suspended()->menroStaff($this->office)->create(),
    };

    $this->actingAs($this->admin)->postJson(route('api.menro.concerns.assignments.store', $this->concern), [
        'assigned_to_id' => $candidate->id,
    ])->assertUnprocessable()->assertJsonValidationErrors(['assigned_to_id' => 'Choose an active staff member of this MENRO office.']);
})->with(['foreign staff', 'community member', 'suspended staff']);

it('reassigns a report and keeps the assignment history', function () {
    $concern = moveTo($this->concern, ConcernStatus::Assigned);
    $other = User::factory()->menroStaff($this->office)->create();

    $this->actingAs($this->admin)->postJson(route('api.menro.concerns.assignments.store', $concern), [
        'assigned_to_id' => $other->id,
    ])->assertOk()->assertJsonPath('data.status.value', 'assigned')
        ->assertJsonCount(2, 'data.assignments');

    expect($concern->fresh()->assigned_to_id)->toBe($other->id)
        ->and($this->staff->can('respond', $concern->fresh()))->toBeFalse()
        ->and($this->staff->can('view', $concern->fresh()))->toBeTrue();
});

it('forbids staff from verifying reports', function () {
    $concern = moveTo($this->concern, ConcernStatus::Assigned);

    transition($this->staff, $concern, ['status' => 'verified'])->assertForbidden();
});

it('returns 404 when unassigned staff try to respond', function () {
    $concern = moveTo($this->concern, ConcernStatus::Assigned);
    $otherStaff = User::factory()->menroStaff($this->office)->create();

    $this->actingAs($otherStaff)->postJson(route('api.menro.concerns.responses.store', $concern), [
        'notes' => 'Trying to respond',
        'visibility' => 'public',
    ])->assertNotFound();
});

it('requires resolution evidence and confirmations', function () {
    $concern = moveTo($this->concern, ConcernStatus::InProgress);

    $this->actingAs($this->staff)->postJson(route('api.menro.concerns.resolution.store', $concern), [
        'description' => 'Cleared the area.',
    ])->assertUnprocessable()->assertJsonValidationErrors([
        'photos' => 'Attach at least one photo showing the completed work.',
        'evidence_confirmed' => 'Confirm that the evidence shows the completed work.',
        'location_confirmed' => 'Confirm the location and completion details.',
    ]);

    expect($concern->fresh()->status)->toBe(ConcernStatus::InProgress);
});

it('reopens a resolved report and keeps the earlier resolution', function () {
    $concern = moveTo($this->concern, ConcernStatus::Resolved);

    $this->actingAs($this->admin)->postJson(route('api.menro.concerns.reopen.store', $concern), [
        'reason' => 'Dumping resumed at the same spot.',
    ])->assertOk()->assertJsonPath('data.status.value', 'in_progress')
        ->assertJsonPath('data.resolution', null)
        ->assertJsonCount(1, 'data.previous_resolutions');

    expect(Resolution::query()->where('environmental_concern_id', $concern->id)->whereNotNull('superseded_at')->count())->toBe(1)
        ->and($concern->fresh()->resolved_at)->toBeNull();
});

it('forbids staff from reopening reports', function () {
    $concern = moveTo($this->concern, ConcernStatus::Resolved);

    $this->actingAs($this->staff)->postJson(route('api.menro.concerns.reopen.store', $concern), ['reason' => 'Reopen please'])
        ->assertForbidden();
});

it('lets administrators set the priority', function () {
    $this->actingAs($this->admin)->patchJson(route('api.menro.concerns.update', $this->concern), ['priority' => 'high'])
        ->assertOk()
        ->assertJsonPath('data.priority', 'high');

    expect($this->concern->fresh()->priority)->toBe(ConcernPriority::High);
});

describe('concern management list', function () {
    it('shows administrators only their municipality', function () {
        EnvironmentalConcern::factory()->inMunicipality($this->foreignMunicipality)->create();

        $this->actingAs($this->admin)->getJson(route('api.menro.concerns.index'))
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.id', $this->concern->id)
            ->assertJsonPath('data.0.reporter.id', $this->reporter->id);
    });

    it('returns 403 when filtering by a municipality outside the user\'s jurisdiction', function () {
        $this->actingAs($this->admin)->getJson(route('api.menro.concerns.index', ['municipality_id' => $this->foreignMunicipality->id]))
            ->assertForbidden();
    });

    it('shows staff only the reports assigned to them', function () {
        moveTo($this->concern, ConcernStatus::Assigned);
        EnvironmentalConcern::factory()->inMunicipality($this->municipality)->create();

        $this->actingAs($this->staff)->getJson(route('api.menro.concerns.index'))
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.id', $this->concern->id);
    });

    it('returns 403 to community members', function () {
        $this->actingAs($this->reporter)->getJson(route('api.menro.concerns.index'))->assertForbidden();
    });

    it('filters by attention criteria', function () {
        EnvironmentalConcern::factory()->inMunicipality($this->municipality)->create(['submitted_at' => now()->subDays(5)]);

        $this->actingAs($this->admin)->getJson(route('api.menro.concerns.index', ['attention' => 1]))
            ->assertOk()
            ->assertJsonCount(1, 'data');
    });

    it('ignores unknown status filters', function () {
        $this->actingAs($this->admin)->getJson(route('api.menro.concerns.index', ['status' => "submitted,'; DROP TABLE users;--"]))
            ->assertOk()
            ->assertJsonCount(1, 'data');
    });
});

it('lists assignable personnel of the administrator\'s office only', function () {
    User::factory()->menroStaff($this->foreignOffice)->create();

    $this->actingAs($this->admin)->getJson(route('api.menro.staff.index'))
        ->assertOk()
        ->assertJsonCount(2, 'data');
});

describe('independent review', function () {
    beforeEach(function () {
        $this->colleague = User::factory()->menroAdmin($this->office)->create();
        $this->own = app(ConcernWorkflowService::class)->submit($this->admin, [
            'municipality_id' => $this->municipality->id,
            'concern_category_id' => $this->category->id,
            'description' => 'Plastic waste dumped along the coastal road near the pier.',
            'latitude' => 12.971,
            'longitude' => 121.471,
        ]);
    });

    it('hides reward decisions from an administrator on their own report', function () {
        $this->actingAs($this->admin)->getJson(route('api.menro.concerns.show', $this->own))
            ->assertOk()
            ->assertJsonPath('data.permissions.own_report', true)
            ->assertJsonPath('data.permissions.actions', ['set_priority']);

        $this->actingAs($this->colleague)->getJson(route('api.menro.concerns.show', $this->own))
            ->assertOk()
            ->assertJsonPath('data.permissions.own_report', false)
            ->assertJsonPath('data.permissions.actions', ['start_verification', 'reject', 'mark_duplicate', 'set_priority']);
    });

    it('refuses verification decisions on a report the administrator submitted', function (string $status) {
        app(ConcernWorkflowService::class)->transition($this->own, ConcernStatus::UnderVerification, $this->colleague);
        $original = EnvironmentalConcern::factory()->inMunicipality($this->municipality)->withStatus(ConcernStatus::Verified)->create();

        transition($this->admin, $this->own, ['status' => $status, 'note' => 'Checked on site.', 'duplicate_of_id' => $original->id])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['status' => 'Another MENRO administrator must review a report you submitted.']);

        expect($this->own->fresh()->status)->toBe(ConcernStatus::UnderVerification)
            ->and(EcoPointTransaction::query()->count())->toBe(0);
    })->with(['under_verification' => 'verified', 'rejected', 'duplicate']);

    it('refuses to start verification of an own report', function () {
        transition($this->admin, $this->own, ['status' => 'under_verification'])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['status']);
    });

    it('lets a colleague verify the report, crediting the reporter as usual', function () {
        transition($this->colleague, $this->own, ['status' => 'under_verification'])->assertOk();
        transition($this->colleague, $this->own, ['status' => 'verified'])->assertOk();

        expect(EcoPointTransaction::query()->where('user_id', $this->admin->id)->sum('points'))->toEqual(25);
    });

    it('refuses to let the reporter resolve or reopen their own report', function () {
        $workflow = app(ConcernWorkflowService::class);
        $workflow->transition($this->own, ConcernStatus::UnderVerification, $this->colleague);
        $workflow->transition($this->own, ConcernStatus::Verified, $this->colleague);
        $workflow->assign($this->own, $this->admin, $this->colleague);
        // Starting work earns nothing, so the reporter may do it.
        $workflow->transition($this->own, ConcernStatus::InProgress, $this->admin);

        $this->actingAs($this->admin)->post(route('api.menro.concerns.resolution.store', $this->own), [
            'description' => 'Waste collected by the barangay.',
            'evidence_confirmed' => '1',
            'location_confirmed' => '1',
            'photos' => [UploadedFile::fake()->image('cleared.jpg')],
        ], ['Accept' => 'application/json'])->assertUnprocessable()
            ->assertJsonValidationErrors(['status' => 'Another MENRO administrator must review a report you submitted.']);

        $workflow->resolve($this->own, $this->colleague, 'Waste collected by the barangay.', [UploadedFile::fake()->image('done.jpg')]);

        $this->actingAs($this->admin)->postJson(route('api.menro.concerns.reopen.store', $this->own), ['reason' => 'Dumping resumed here.'])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['status' => 'Another MENRO administrator must review a report you submitted.']);

        expect($this->own->fresh()->status)->toBe(ConcernStatus::Resolved);
    });

    it('applies to system administrators too', function () {
        $systemAdmin = User::factory()->systemAdmin()->create();
        $own = app(ConcernWorkflowService::class)->submit($systemAdmin, [
            'municipality_id' => $this->municipality->id,
            'concern_category_id' => $this->category->id,
            'description' => 'Oil sheen on the river near the bridge.',
            'latitude' => 12.972,
            'longitude' => 121.472,
        ]);

        transition($systemAdmin, $own, ['status' => 'under_verification'])->assertUnprocessable();
    });
});
