<?php

use App\Enums\ConcernStatus;
use App\Models\Challenge;
use App\Models\ConcernCategory;
use App\Models\User;
use App\Notifications\ConcernStatusUpdated;
use App\Notifications\ConcernSubmittedForReview;
use App\Services\ConcernWorkflowService;
use App\Services\PointLedger;
use App\Services\SystemSettings;
use Illuminate\Support\Facades\Notification;

beforeEach(function () {
    ['municipality' => $this->municipality, 'office' => $this->office] = createTenant();
    $this->resident = User::factory()->community($this->municipality)->create();
    $this->menroAdmin = User::factory()->menroAdmin($this->office)->create();
    $this->systemAdmin = User::factory()->systemAdmin()->create();
});

function switchSetting(string $key, bool $value): void
{
    app(SystemSettings::class)->update([$key => $value], test()->systemAdmin);
}

function submittedConcern()
{
    return app(ConcernWorkflowService::class)->submit(test()->resident, [
        'municipality_id' => test()->municipality->id,
        'concern_category_id' => ConcernCategory::factory()->create()->id,
        'description' => 'Plastic waste washed up along the shoreline after high tide.',
        'latitude' => 12.97,
        'longitude' => 121.47,
    ]);
}

it('hides challenges from community members when switched off', function () {
    $challenge = Challenge::factory()->platform()->active()->create();
    switchSetting('features.challenges', false);

    $this->actingAs($this->resident)->getJson(route('api.challenges.index'))->assertNotFound()->assertJsonPath('message', 'This feature is turned off.');
    $this->actingAs($this->resident)->getJson(route('api.challenges.show', $challenge))->assertNotFound();
    $this->actingAs($this->resident)->postJson(route('api.challenges.enroll', $challenge))->assertNotFound();
    $this->actingAs($this->resident)->deleteJson(route('api.challenges.withdraw', $challenge))->assertNotFound();

    // Staff can still manage challenges.
    $this->actingAs($this->systemAdmin)->getJson(route('api.manage.challenges.index'))->assertOk();
    $this->actingAs($this->menroAdmin)->getJson(route('api.challenges.index'))->assertOk();

    switchSetting('features.challenges', true);
    $this->actingAs($this->resident)->getJson(route('api.challenges.index'))->assertOk();
});

it('hides points, badges, and leaderboards from community members but keeps awarding points', function () {
    switchSetting('features.gamification', false);

    $this->actingAs($this->resident)->getJson(route('api.gamification.summary'))->assertNotFound();
    $this->actingAs($this->resident)->getJson(route('api.badges.index'))->assertNotFound();
    $this->actingAs($this->resident)->getJson(route('api.leaderboard'))->assertNotFound();

    // The MENRO participation page still shows the leaderboard.
    $this->actingAs($this->menroAdmin)->getJson(route('api.leaderboard', ['municipality_id' => $this->municipality->id]))->assertOk();

    $concern = submittedConcern();
    app(ConcernWorkflowService::class)->transition($concern, ConcernStatus::UnderVerification, $this->menroAdmin);
    app(ConcernWorkflowService::class)->transition($concern, ConcernStatus::Verified, $this->menroAdmin);

    expect(app(PointLedger::class)->balance($this->resident))->toBe(25);
});

it('stops new-report notifications to administrators when switched off', function () {
    Notification::fake();
    switchSetting('notifications.notify_admins_on_submission', false);

    submittedConcern();

    Notification::assertNothingSentTo($this->menroAdmin);
});

it('stops status notifications to reporters when switched off', function () {
    Notification::fake();
    $concern = submittedConcern();

    switchSetting('notifications.notify_reporter_on_status_change', false);
    app(ConcernWorkflowService::class)->transition($concern, ConcernStatus::UnderVerification, $this->menroAdmin);
    Notification::assertNotSentTo($this->resident, ConcernStatusUpdated::class);

    switchSetting('notifications.notify_reporter_on_status_change', true);
    app(ConcernWorkflowService::class)->transition($concern, ConcernStatus::Verified, $this->menroAdmin);
    Notification::assertSentTo($this->resident, ConcernStatusUpdated::class);
});

it('notifies administrators of new reports by default', function () {
    Notification::fake();

    submittedConcern();

    Notification::assertSentTo($this->menroAdmin, ConcernSubmittedForReview::class);
});
