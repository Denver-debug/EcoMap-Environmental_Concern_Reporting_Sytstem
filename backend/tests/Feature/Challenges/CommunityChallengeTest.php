<?php

use App\Enums\ChallengeStatus;
use App\Enums\ChallengeType;
use App\Models\Challenge;
use App\Models\ChallengeParticipation;
use App\Models\User;

beforeEach(function () {
    ['municipality' => $this->municipality] = createTenant();
    ['municipality' => $this->foreignMunicipality] = createTenant();
    $this->resident = User::factory()->community($this->municipality)->create();
});

it('lists published challenges open to the resident\'s municipality', function () {
    $local = Challenge::factory()->forMunicipality($this->municipality)->active()->create();
    $platform = Challenge::factory()->platform()->status(ChallengeStatus::Scheduled)->create();
    Challenge::factory()->forMunicipality($this->municipality)->create();
    Challenge::factory()->forMunicipality($this->foreignMunicipality)->active()->create();

    $ids = collect($this->actingAs($this->resident)->getJson(route('api.challenges.index'))->assertOk()->json('data'))->pluck('id');

    expect($ids->all())->toEqualCanonicalizing([$local->id, $platform->id]);
});

it('filters missions', function () {
    $mission = Challenge::factory()->forMunicipality($this->municipality)->active()->create(['type' => ChallengeType::TimeBoundMission]);
    Challenge::factory()->forMunicipality($this->municipality)->active()->create();

    $this->actingAs($this->resident)->getJson(route('api.challenges.index', ['type' => 'time_bound_mission']))
        ->assertOk()
        ->assertJsonCount(1, 'data')
        ->assertJsonPath('data.0.id', $mission->id)
        ->assertJsonPath('data.0.is_mission', true);
});

it('returns 404 for a challenge in another municipality', function () {
    $foreign = Challenge::factory()->forMunicipality($this->foreignMunicipality)->active()->create();

    $this->actingAs($this->resident)->getJson(route('api.challenges.show', $foreign))->assertNotFound();
    $this->actingAs($this->resident)->postJson(route('api.challenges.enroll', $foreign))->assertNotFound();
});

it('returns 404 for an unpublished draft', function () {
    $draft = Challenge::factory()->forMunicipality($this->municipality)->create();

    $this->actingAs($this->resident)->getJson(route('api.challenges.show', $draft))->assertNotFound();
});

it('enrolls once and shows the resident\'s participation', function () {
    $challenge = Challenge::factory()->forMunicipality($this->municipality)->active()->create(['requires_enrollment' => true]);

    $this->actingAs($this->resident)->postJson(route('api.challenges.enroll', $challenge))->assertCreated();
    $this->actingAs($this->resident)->postJson(route('api.challenges.enroll', $challenge))->assertOk();

    $this->actingAs($this->resident)->getJson(route('api.challenges.show', $challenge))
        ->assertOk()
        ->assertJsonPath('data.my_participation.progress', 0)
        ->assertJsonPath('data.participants_count', 1);
});

it('ignores client-supplied progress when enrolling', function () {
    $challenge = Challenge::factory()->forMunicipality($this->municipality)->active()->create();

    $this->actingAs($this->resident)->postJson(route('api.challenges.enroll', $challenge), ['progress' => 99, 'completed_at' => now()])->assertCreated();

    expect(ChallengeParticipation::query()->sole()->progress)->toBe(0);
});

it('refuses enrollment in a completed challenge', function () {
    $challenge = Challenge::factory()->forMunicipality($this->municipality)->status(ChallengeStatus::Completed)->create();

    $this->actingAs($this->resident)->postJson(route('api.challenges.enroll', $challenge))
        ->assertUnprocessable()
        ->assertJsonValidationErrors(['challenge']);
});

it('lets a resident leave only before progress is recorded', function () {
    $challenge = Challenge::factory()->forMunicipality($this->municipality)->active()->create();
    $this->actingAs($this->resident)->postJson(route('api.challenges.enroll', $challenge))->assertCreated();

    $this->actingAs($this->resident)->deleteJson(route('api.challenges.withdraw', $challenge))->assertNoContent();

    $this->actingAs($this->resident)->postJson(route('api.challenges.enroll', $challenge))->assertCreated();
    ChallengeParticipation::query()->sole()->forceFill(['progress' => 1])->save();

    $this->actingAs($this->resident)->deleteJson(route('api.challenges.withdraw', $challenge))->assertUnprocessable();
});
