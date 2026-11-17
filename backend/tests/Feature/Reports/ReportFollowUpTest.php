<?php

use App\Enums\ConcernStatus;
use App\Enums\FollowUpOutcome;
use App\Models\ActivityLog;
use App\Models\ConcernCategory;
use App\Models\ConcernFollowUp;
use App\Models\EnvironmentalConcern;
use App\Models\User;
use App\Notifications\ConcernFollowUpAnswered;
use App\Notifications\ConcernFollowUpRequested;
use App\Services\ConcernWorkflowService;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Storage;

beforeEach(function () {
    Storage::fake('local');

    ['municipality' => $this->municipality, 'office' => $this->office] = createTenant();
    $this->admin = User::factory()->menroAdmin($this->office)->create();
    $this->staff = User::factory()->menroStaff($this->office)->create();
    $this->reporter = User::factory()->community($this->municipality)->create();

    $workflow = app(ConcernWorkflowService::class);
    $this->concern = $workflow->submit($this->reporter, [
        'municipality_id' => $this->municipality->id,
        'concern_category_id' => ConcernCategory::factory()->create()->id,
        'description' => 'Garbage dumped beside the river bank behind the market.',
        'latitude' => 12.97,
        'longitude' => 121.47,
    ]);
    $workflow->transition($this->concern, ConcernStatus::UnderVerification, $this->admin);
    $workflow->transition($this->concern, ConcernStatus::Verified, $this->admin);
    $workflow->assign($this->concern, $this->staff, $this->admin);
    $workflow->transition($this->concern, ConcernStatus::InProgress, $this->staff);
    $workflow->resolve($this->concern, $this->staff, 'Garbage collected and hauled away.', [UploadedFile::fake()->image('done.jpg')]);
});

function followUp(User $user, EnvironmentalConcern $concern, string $note = 'The garbage is back at the same spot this week.')
{
    return test()->actingAs($user)->postJson(route('api.reports.follow-up.store', $concern), ['note' => $note]);
}

it('offers the reporter a follow-up on a resolved report', function () {
    $this->actingAs($this->reporter)->getJson(route('api.reports.show', $this->concern))
        ->assertOk()
        ->assertJsonPath('data.permissions.can_follow_up', true)
        ->assertJsonPath('data.follow_up', null)
        ->assertJsonPath('data.follow_up_until', fn (string $until) => now()->addDays(13)->isBefore($until));
});

it('records the follow-up and tells the office', function () {
    Notification::fake();

    followUp($this->reporter, $this->concern)
        ->assertCreated()
        ->assertJsonPath('data.status.value', 'resolved')
        ->assertJsonPath('data.follow_up.note', 'The garbage is back at the same spot this week.')
        ->assertJsonPath('data.follow_up.closed_at', null)
        ->assertJsonPath('data.permissions.can_follow_up', false);

    Notification::assertSentTo($this->admin, ConcernFollowUpRequested::class);
    Notification::assertSentTo($this->staff, ConcernFollowUpRequested::class);
    Notification::assertNotSentTo($this->reporter, ConcernFollowUpRequested::class);
    expect(ActivityLog::query()->where('action', 'concern.follow_up_requested')->count())->toBe(1);
});

it('accepts one follow-up per resolution', function () {
    followUp($this->reporter, $this->concern)->assertCreated();

    followUp($this->reporter, $this->concern)
        ->assertUnprocessable()
        ->assertJsonValidationErrors(['note' => 'You already told MENRO about this. They will reopen the report or reply to you.']);
});

it('closes the follow-up window after the configured days', function () {
    $this->travel(15)->days();

    followUp($this->reporter, $this->concern)
        ->assertUnprocessable()
        ->assertJsonValidationErrors(['note']);

    $this->actingAs($this->reporter)->getJson(route('api.reports.show', $this->concern))
        ->assertJsonPath('data.permissions.can_follow_up', false);
});

it('refuses follow-ups on reports that are not resolved', function () {
    $open = EnvironmentalConcern::factory()->inMunicipality($this->municipality)->reportedBy($this->reporter)
        ->withStatus(ConcernStatus::InProgress)->create();

    followUp($this->reporter, $open)
        ->assertUnprocessable()
        ->assertJsonValidationErrors(['note' => 'Only resolved reports can be followed up.']);
});

it('answers 404 to anyone but the reporter', function () {
    followUp(User::factory()->community($this->municipality)->create(), $this->concern)->assertNotFound();
    followUp($this->admin, $this->concern)->assertNotFound();
});

it('validates the note', function () {
    followUp($this->reporter, $this->concern, 'Still')
        ->assertUnprocessable()
        ->assertJsonValidationErrors(['note']);
});

it('marks the report as needing attention until MENRO answers', function () {
    followUp($this->reporter, $this->concern)->assertCreated();

    $this->actingAs($this->admin)->getJson(route('api.menro.concerns.index', ['attention' => 1, 'status' => 'resolved']))
        ->assertOk()
        ->assertJsonCount(1, 'data');

    $this->actingAs($this->admin)->getJson(route('api.menro.dashboard'))
        ->assertOk()
        ->assertJsonPath('data.needs_attention.0.id', $this->concern->id)
        ->assertJsonPath('data.needs_attention.0.reasons', ['Reporter says it persists']);

    $this->actingAs($this->admin)->getJson(route('api.menro.concerns.show', $this->concern))
        ->assertJsonPath('data.permissions.actions', ['reopen', 'answer_follow_up']);
});

it('keeps the report resolved with a reply to the reporter', function () {
    followUp($this->reporter, $this->concern)->assertCreated();
    Notification::fake();

    $this->actingAs($this->admin)->postJson(route('api.menro.concerns.follow-up.close', $this->concern), [
        'reply' => 'That pile is on private land; the owner was notified to clear it.',
    ])->assertOk()
        ->assertJsonPath('data.status.value', 'resolved')
        ->assertJsonPath('data.follow_up.outcome', 'kept_resolved')
        ->assertJsonPath('data.permissions.actions', ['reopen']);

    Notification::assertSentTo($this->reporter, ConcernFollowUpAnswered::class,
        fn (ConcernFollowUpAnswered $notification) => str_contains($notification->toArray($this->reporter)['body'], 'private land'));

    $this->actingAs($this->admin)->getJson(route('api.menro.concerns.index', ['attention' => 1, 'status' => 'resolved']))
        ->assertJsonCount(0, 'data');

    $this->actingAs($this->reporter)->getJson(route('api.reports.show', $this->concern))
        ->assertJsonPath('data.follow_up.reply', 'That pile is on private land; the owner was notified to clear it.')
        ->assertJsonPath('data.permissions.can_follow_up', false);
});

it('closes the follow-up when MENRO reopens the report', function () {
    followUp($this->reporter, $this->concern)->assertCreated();

    $this->actingAs($this->admin)->postJson(route('api.menro.concerns.reopen.store', $this->concern), [
        'reason' => 'Dumping resumed; sending the team back.',
    ])->assertOk()
        ->assertJsonPath('data.status.value', 'in_progress')
        ->assertJsonPath('data.follow_up.outcome', 'reopened')
        ->assertJsonPath('data.follow_up.reply', 'Dumping resumed; sending the team back.');

    expect(ConcernFollowUp::query()->sole()->outcome)->toBe(FollowUpOutcome::Reopened);
});

it('allows a new follow-up after the report is resolved again', function () {
    followUp($this->reporter, $this->concern)->assertCreated();
    $workflow = app(ConcernWorkflowService::class);
    $workflow->reopen($this->concern, $this->admin, 'Dumping resumed at the same spot.');
    $workflow->resolve($this->concern, $this->staff, 'Cleared again and signage installed.', [UploadedFile::fake()->image('again.jpg')]);

    followUp($this->reporter, $this->concern, 'New bags were dumped after the signage went up.')->assertCreated();

    expect(ConcernFollowUp::query()->count())->toBe(2);
});

it('lets only administrators answer a follow-up', function () {
    followUp($this->reporter, $this->concern)->assertCreated();

    $this->actingAs($this->staff)->postJson(route('api.menro.concerns.follow-up.close', $this->concern), ['reply' => 'Looks fine to me.'])
        ->assertForbidden();
});

it('refuses to answer when no follow-up is open', function () {
    $this->actingAs($this->admin)->postJson(route('api.menro.concerns.follow-up.close', $this->concern), ['reply' => 'Nothing to answer.'])
        ->assertUnprocessable()
        ->assertJsonValidationErrors(['reply']);
});
