<?php

use App\Enums\ChallengeStatus;
use App\Enums\ScoringMethod;
use App\Models\Challenge;
use App\Models\ChallengeParticipation;
use App\Models\ChallengeRevision;
use App\Models\EcoPointTransaction;
use App\Models\User;
use App\Services\Challenges\ChallengeLifecycleService;

beforeEach(function () {
    ['municipality' => $this->municipality, 'office' => $this->office] = createTenant();
    $this->admin = User::factory()->menroAdmin($this->office)->create();
});

function act(Challenge $challenge, string $action)
{
    return test()->actingAs(test()->admin)->postJson(route('api.manage.challenges.transitions.store', $challenge), ['action' => $action]);
}

it('schedules a draft that starts in the future', function () {
    $challenge = Challenge::factory()->forMunicipality($this->municipality)->create();

    act($challenge, 'publish')->assertOk()->assertJsonPath('data.status.value', 'scheduled');

    expect($challenge->fresh()->published_at)->not->toBeNull();
});

it('activates a draft whose start has passed', function () {
    $challenge = Challenge::factory()->forMunicipality($this->municipality)->create(['starts_at' => now()->subHour()]);

    act($challenge, 'publish')->assertOk()->assertJsonPath('data.status.value', 'active');
});

it('refuses to publish a challenge whose end has passed', function () {
    $challenge = Challenge::factory()->forMunicipality($this->municipality)->create([
        'starts_at' => now()->subDays(10),
        'ends_at' => now()->subDay(),
    ]);

    act($challenge, 'publish')->assertUnprocessable()->assertJsonValidationErrors(['action']);
});

it('pauses, resumes, completes, and archives', function () {
    $challenge = Challenge::factory()->forMunicipality($this->municipality)->active()->create();

    act($challenge, 'pause')->assertOk()->assertJsonPath('data.status.value', 'paused');
    act($challenge, 'resume')->assertOk()->assertJsonPath('data.status.value', 'active');
    act($challenge, 'complete')->assertOk()->assertJsonPath('data.status.value', 'completed');
    act($challenge, 'archive')->assertOk()->assertJsonPath('data.status.value', 'archived');

    expect(ChallengeRevision::query()->where('challenge_id', $challenge->id)->where('change_type', 'status_changed')->count())->toBe(4);
});

it('rejects a transition the lifecycle does not allow', function () {
    $challenge = Challenge::factory()->forMunicipality($this->municipality)->create();

    act($challenge, 'pause')->assertUnprocessable()->assertJsonValidationErrors(['action' => 'A draft challenge cannot be moved to paused.']);
});

it('starts a scheduled challenge early only through the explicit start action', function () {
    $challenge = Challenge::factory()->forMunicipality($this->municipality)->status(ChallengeStatus::Scheduled)->create();

    act($challenge, 'start')->assertOk()->assertJsonPath('data.status.value', 'active');

    expect($challenge->fresh()->starts_at->lte(now()))->toBeTrue()
        ->and($challenge->fresh()->rules_version)->toBe(2);
});

it('returns 403 when another municipality\'s administrator acts on the challenge', function () {
    ['office' => $foreignOffice] = createTenant();
    $challenge = Challenge::factory()->forMunicipality($this->municipality)->create();

    $this->actingAs(User::factory()->menroAdmin($foreignOffice)->create())
        ->postJson(route('api.manage.challenges.transitions.store', $challenge), ['action' => 'publish'])
        ->assertForbidden();
});

describe('scheduler', function () {
    it('activates due challenges and completes ended ones', function () {
        $due = Challenge::factory()->forMunicipality($this->municipality)->status(ChallengeStatus::Scheduled)->create(['starts_at' => now()->subMinute()]);
        $ended = Challenge::factory()->forMunicipality($this->municipality)->active()->create(['ends_at' => now()->subMinute()]);
        $future = Challenge::factory()->forMunicipality($this->municipality)->status(ChallengeStatus::Scheduled)->create();

        $this->artisan('ecomap:sync-challenges')->assertSuccessful();

        expect($due->fresh()->status)->toBe(ChallengeStatus::Active)
            ->and($ended->fresh()->status)->toBe(ChallengeStatus::Completed)
            ->and($ended->fresh()->completed_at->equalTo($ended->ends_at))->toBeTrue()
            ->and($future->fresh()->status)->toBe(ChallengeStatus::Scheduled);
    });

    it('is idempotent and never rewards twice', function () {
        $challenge = Challenge::factory()->forMunicipality($this->municipality)->active()->create([
            'ends_at' => now()->subMinute(),
            'scoring_method' => ScoringMethod::RankedIndividual,
            'target_value' => 1,
            'max_rewarded_participants' => 1,
        ]);
        $resident = User::factory()->community($this->municipality)->create();
        ChallengeParticipation::query()->create(['challenge_id' => $challenge->id, 'user_id' => $resident->id, 'enrolled_at' => now()->subDay()])
            ->forceFill(['progress' => 2])->save();

        $service = app(ChallengeLifecycleService::class);
        $service->syncDue();
        $service->syncDue();
        $this->artisan('ecomap:sync-challenges')->assertSuccessful();

        expect(EcoPointTransaction::query()->where('challenge_id', $challenge->id)->count())->toBe(1)
            ->and(ChallengeRevision::query()->where('challenge_id', $challenge->id)->where('change_type', 'completed')->count())->toBe(1)
            ->and(ChallengeRevision::query()->where('challenge_id', $challenge->id)->where('change_type', 'status_changed')->count())->toBe(1);
    });
});

it('keeps the completion snapshot after the challenge is archived', function () {
    $challenge = Challenge::factory()->forMunicipality($this->municipality)->active()->create(['reward_points' => 50]);

    act($challenge, 'complete')->assertOk();
    act($challenge, 'archive')->assertOk();

    $snapshot = ChallengeRevision::query()->where('challenge_id', $challenge->id)->where('change_type', 'completed')->sole()->snapshot;
    expect($snapshot['rules']['reward_points'])->toBe(50)
        ->and($snapshot)->toHaveKeys(['standings', 'participants', 'rewarded', 'points_issued']);
});
