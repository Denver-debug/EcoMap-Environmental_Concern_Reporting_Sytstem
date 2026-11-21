<?php

use App\Enums\ChallengeMetric;
use App\Enums\ChallengeScope;
use App\Enums\ConcernStatus;
use App\Models\Barangay;
use App\Models\Challenge;
use App\Models\ChallengeParticipation;
use App\Models\ConcernCategory;
use App\Models\EcoEvent;
use App\Models\GalleryPost;
use App\Models\User;
use App\Services\ConcernWorkflowService;

/*
| Missions are not only about reporting concerns: attending eco events
| and clean-up posts MENRO approved count too, through the same rules.
*/

beforeEach(function () {
    ['municipality' => $this->municipality, 'office' => $this->office, 'barangay' => $this->barangay] = createTenant();
    $this->admin = User::factory()->menroAdmin($this->office)->create();
    $this->staff = User::factory()->menroStaff($this->office)->create();
    $this->resident = User::factory()->community($this->municipality, $this->barangay)->create();
    $this->event = EcoEvent::factory()->forMunicipality($this->municipality)->ongoing()->create(['points' => 0]);
});

function checkIn(User $resident, EcoEvent $event): void
{
    $ticket = test()->actingAs($resident)->postJson(route('api.events.register', $event))->json('data.ticket_code');
    test()->actingAs(test()->staff)->postJson(route('api.manage.events.check-ins.store', $event), ['ticket' => $ticket])->assertOk();
}

function missionProgress(Challenge $challenge, User $user): int
{
    return (int) ChallengeParticipation::query()->where('challenge_id', $challenge->id)->where('user_id', $user->id)->value('progress');
}

it('counts an eco event check-in toward an attendance mission, once', function () {
    $mission = Challenge::factory()->forMunicipality($this->municipality)->active()->create(['metric' => ChallengeMetric::EventsAttended, 'target_value' => 2]);

    checkIn($this->resident, $this->event);
    $this->actingAs($this->staff)->postJson(route('api.manage.events.check-ins.store', $this->event), ['registration_id' => $this->event->registrations()->value('id')])->assertOk();

    expect(missionProgress($mission, $this->resident))->toBe(1);

    $this->actingAs($this->resident)->getJson(route('api.challenges.show', $mission))
        ->assertOk()
        ->assertJsonPath('data.my_contributions.0.kind', 'event')
        ->assertJsonPath('data.my_contributions.0.label', $this->event->title);
});

it('counts check-ins only from the selected barangays of a barangay mission', function () {
    $mission = Challenge::factory()->forMunicipality($this->municipality)->active()->create(['metric' => ChallengeMetric::EventsAttended, 'scope' => ChallengeScope::Barangay]);
    $mission->barangays()->attach(Barangay::factory()->create(['municipality_id' => $this->municipality->id]));

    checkIn($this->resident, $this->event);

    expect(ChallengeParticipation::query()->where('challenge_id', $mission->id)->exists())->toBeFalse();
});

it('keeps report, clean-up, and attendance missions apart', function () {
    $cleanUps = Challenge::factory()->forMunicipality($this->municipality)->active()->create(['metric' => ChallengeMetric::ApprovedCleanups]);
    $reports = Challenge::factory()->forMunicipality($this->municipality)->active()->create(['metric' => ChallengeMetric::VerifiedReports]);

    checkIn($this->resident, $this->event);
    $workflow = app(ConcernWorkflowService::class);
    $concern = $workflow->submit($this->resident, [
        'municipality_id' => $this->municipality->id,
        'concern_category_id' => ConcernCategory::factory()->create()->id,
        'description' => 'Plastic waste piled at the river bank.',
        'latitude' => 12.97,
        'longitude' => 121.47,
    ]);
    $workflow->transition($concern, ConcernStatus::UnderVerification, $this->admin);
    $workflow->transition($concern, ConcernStatus::Verified, $this->admin);

    expect(missionProgress($cleanUps, $this->resident))->toBe(0)
        ->and(missionProgress($reports, $this->resident))->toBe(1);

    $post = GalleryPost::factory()->by($this->resident)->create(['created_at' => now()]);
    $this->actingAs($this->admin)->postJson(route('api.manage.gallery.review', $post), ['action' => 'approve'])->assertOk();

    expect(missionProgress($cleanUps, $this->resident))->toBe(1)
        ->and(missionProgress($reports, $this->resident))->toBe(1);
});

it('does not count clean-ups posted before the mission started', function () {
    $mission = Challenge::factory()->forMunicipality($this->municipality)->active()->create(['metric' => ChallengeMetric::ApprovedCleanups, 'starts_at' => now()->subHour()]);
    $post = GalleryPost::factory()->by($this->resident)->create(['created_at' => now()->subDays(2)]);

    $this->actingAs($this->admin)->postJson(route('api.manage.gallery.review', $post), ['action' => 'approve'])->assertOk();

    expect(ChallengeParticipation::query()->where('challenge_id', $mission->id)->exists())->toBeFalse();
});
