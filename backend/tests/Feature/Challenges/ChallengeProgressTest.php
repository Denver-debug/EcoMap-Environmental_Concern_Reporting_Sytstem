<?php

use App\Enums\BadgeCriteria;
use App\Enums\ChallengeMetric;
use App\Enums\ChallengeScope;
use App\Enums\ChallengeStatus;
use App\Enums\ConcernStatus;
use App\Enums\ScoringMethod;
use App\Models\Badge;
use App\Models\Barangay;
use App\Models\Challenge;
use App\Models\ChallengeParticipation;
use App\Models\ChallengeProgressEvent;
use App\Models\ConcernCategory;
use App\Models\EcoPointTransaction;
use App\Models\EnvironmentalConcern;
use App\Models\User;
use App\Services\Challenges\ChallengeLifecycleService;
use App\Services\Challenges\ChallengeProgressService;
use App\Services\ConcernWorkflowService;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;

beforeEach(function () {
    Storage::fake('local');

    ['municipality' => $this->municipality, 'office' => $this->office, 'barangay' => $this->barangay] = createTenant();
    ['municipality' => $this->foreignMunicipality, 'office' => $this->foreignOffice] = createTenant();
    $this->admin = User::factory()->menroAdmin($this->office)->create();
    $this->foreignAdmin = User::factory()->menroAdmin($this->foreignOffice)->create();
    $this->resident = User::factory()->community($this->municipality)->create();
    $this->category = ConcernCategory::factory()->create();
});

/**
 * Submit and verify a report through the real workflow.
 */
function verifiedReport(User $reporter, array $overrides = [], array $photos = []): EnvironmentalConcern
{
    $municipalityId = $overrides['municipality_id'] ?? test()->municipality->id;
    $admin = $municipalityId === test()->municipality->id ? test()->admin : test()->foreignAdmin;
    $workflow = app(ConcernWorkflowService::class);

    $concern = $workflow->submit($reporter, [
        'municipality_id' => $municipalityId,
        'barangay_id' => $overrides['barangay_id'] ?? null,
        'concern_category_id' => $overrides['concern_category_id'] ?? test()->category->id,
        'description' => 'Open burning of plastic waste near the school.',
        'latitude' => 12.97,
        'longitude' => 121.47,
    ], $photos);

    $workflow->transition($concern, ConcernStatus::UnderVerification, $admin);
    $workflow->transition($concern, ConcernStatus::Verified, $admin);

    return $concern->fresh();
}

function progressOf(Challenge $challenge, User $user): int
{
    return (int) ChallengeParticipation::query()->where('challenge_id', $challenge->id)->where('user_id', $user->id)->value('progress');
}

it('counts a verified report toward an active municipality challenge', function () {
    $challenge = Challenge::factory()->forMunicipality($this->municipality)->active()->create();

    verifiedReport($this->resident);

    expect(progressOf($challenge, $this->resident))->toBe(1);
});

it('does not count submitted, unverified reports', function () {
    $challenge = Challenge::factory()->forMunicipality($this->municipality)->active()->create();

    app(ConcernWorkflowService::class)->submit($this->resident, [
        'municipality_id' => $this->municipality->id,
        'concern_category_id' => $this->category->id,
        'description' => 'Waste pile beside the market road.',
        'latitude' => 12.97,
        'longitude' => 121.47,
    ]);

    expect(ChallengeParticipation::query()->where('challenge_id', $challenge->id)->exists())->toBeFalse();
});

it('ignores reports from another municipality', function () {
    $challenge = Challenge::factory()->forMunicipality($this->municipality)->active()->create();
    $outsider = User::factory()->community($this->foreignMunicipality)->create();

    verifiedReport($outsider, ['municipality_id' => $this->foreignMunicipality->id]);

    expect(ChallengeProgressEvent::query()->where('challenge_id', $challenge->id)->exists())->toBeFalse();
});

it('counts reports from every municipality in a platform challenge', function () {
    $challenge = Challenge::factory()->platform()->active()->create();
    $outsider = User::factory()->community($this->foreignMunicipality)->create();

    verifiedReport($this->resident);
    verifiedReport($outsider, ['municipality_id' => $this->foreignMunicipality->id]);

    expect(ChallengeProgressEvent::query()->where('challenge_id', $challenge->id)->count())->toBe(2);
});

it('counts only reports in the selected barangays', function () {
    $challenge = Challenge::factory()->forMunicipality($this->municipality)->active()->create(['scope' => ChallengeScope::Barangay]);
    $challenge->barangays()->attach($this->barangay);
    $otherBarangay = Barangay::factory()->create(['municipality_id' => $this->municipality->id]);

    verifiedReport($this->resident, ['barangay_id' => $otherBarangay->id]);
    verifiedReport($this->resident, ['barangay_id' => $this->barangay->id]);

    expect(progressOf($challenge, $this->resident))->toBe(1);
});

it('counts only reports in the selected categories', function () {
    $challenge = Challenge::factory()->forMunicipality($this->municipality)->active()->create();
    $coastal = ConcernCategory::factory()->create();
    $challenge->categories()->attach($coastal);

    verifiedReport($this->resident);
    verifiedReport($this->resident, ['concern_category_id' => $coastal->id]);

    expect(progressOf($challenge, $this->resident))->toBe(1);
});

it('requires enrollment before reports count when configured', function () {
    $challenge = Challenge::factory()->forMunicipality($this->municipality)->active()->create(['requires_enrollment' => true]);

    verifiedReport($this->resident);
    expect(ChallengeParticipation::query()->where('challenge_id', $challenge->id)->exists())->toBeFalse();

    $this->travel(1)->minutes();
    $this->actingAs($this->resident)->postJson(route('api.challenges.enroll', $challenge))->assertCreated();
    $this->travel(1)->minutes();
    verifiedReport($this->resident);

    expect(progressOf($challenge, $this->resident))->toBe(1);
});

it('counts only reports with photo evidence for evidence challenges', function () {
    $challenge = Challenge::factory()->forMunicipality($this->municipality)->active()->create(['metric' => ChallengeMetric::VerifiedReportsWithEvidence]);

    verifiedReport($this->resident);
    verifiedReport($this->resident, photos: [UploadedFile::fake()->image('site.jpg')]);

    expect(progressOf($challenge, $this->resident))->toBe(1);
});

it('counts each category once for distinct category challenges', function () {
    $challenge = Challenge::factory()->forMunicipality($this->municipality)->active()->create(['metric' => ChallengeMetric::DistinctCategories]);
    $water = ConcernCategory::factory()->create();

    verifiedReport($this->resident);
    verifiedReport($this->resident);
    verifiedReport($this->resident, ['concern_category_id' => $water->id]);

    expect(progressOf($challenge, $this->resident))->toBe(2);
});

it('enforces the daily cap per participant', function () {
    $challenge = Challenge::factory()->forMunicipality($this->municipality)->active()->create(['per_user_daily_cap' => 2, 'target_value' => 10]);

    foreach (range(1, 3) as $ignored) {
        verifiedReport($this->resident);
    }

    expect(progressOf($challenge, $this->resident))->toBe(2);
});

it('never counts the same report twice', function () {
    $challenge = Challenge::factory()->forMunicipality($this->municipality)->active()->create();
    $concern = verifiedReport($this->resident);

    app(ChallengeProgressService::class)->recordConcernEvent($concern, ConcernStatus::Verified, now());
    app(ChallengeProgressService::class)->recordConcernEvent($concern, ConcernStatus::Verified, now());

    expect(progressOf($challenge, $this->resident))->toBe(1);
});

it('does not count reports while a challenge is paused', function () {
    $challenge = Challenge::factory()->forMunicipality($this->municipality)->status(ChallengeStatus::Paused)->create(['starts_at' => now()->subDay()]);

    verifiedReport($this->resident);

    expect(ChallengeParticipation::query()->where('challenge_id', $challenge->id)->exists())->toBeFalse();
});

it('rewards points and a badge once when the goal is reached', function () {
    $badge = Badge::factory()->criteria(BadgeCriteria::Manual, 1)->create(['name' => 'Coastal Guardian']);
    $challenge = Challenge::factory()->forMunicipality($this->municipality)->active()->create([
        'target_value' => 2,
        'reward_points' => 60,
        'reward_badge_id' => $badge->id,
    ]);

    verifiedReport($this->resident);
    verifiedReport($this->resident);
    verifiedReport($this->resident);

    $participation = ChallengeParticipation::query()->where('challenge_id', $challenge->id)->sole();
    expect($participation->completed_at)->not->toBeNull()
        ->and($participation->rewarded_at)->not->toBeNull()
        ->and(EcoPointTransaction::query()->where('challenge_id', $challenge->id)->sole()->points)->toBe(60)
        ->and($this->resident->badges()->where('badges.id', $badge->id)->exists())->toBeTrue();
});

it('stops rewarding once the reward limit is reached', function () {
    $challenge = Challenge::factory()->forMunicipality($this->municipality)->active()->create([
        'target_value' => 1,
        'max_rewarded_participants' => 1,
    ]);
    $second = User::factory()->community($this->municipality)->create();

    verifiedReport($this->resident);
    verifiedReport($second);

    expect(EcoPointTransaction::query()->where('challenge_id', $challenge->id)->count())->toBe(1)
        ->and(ChallengeParticipation::query()->where('challenge_id', $challenge->id)->whereNotNull('completed_at')->count())->toBe(2);
});

it('rewards the top participants of a ranked challenge at completion', function () {
    $challenge = Challenge::factory()->forMunicipality($this->municipality)->active()->create([
        'scoring_method' => ScoringMethod::RankedIndividual,
        'target_value' => 1,
        'max_rewarded_participants' => 1,
        'reward_points' => 100,
    ]);
    $runnerUp = User::factory()->community($this->municipality)->create();

    verifiedReport($this->resident);
    verifiedReport($this->resident);
    verifiedReport($runnerUp);

    expect(EcoPointTransaction::query()->where('challenge_id', $challenge->id)->count())->toBe(0);

    app(ChallengeLifecycleService::class)->apply($challenge, 'complete', $this->admin);

    expect(EcoPointTransaction::query()->where('challenge_id', $challenge->id)->sole()->user_id)->toBe($this->resident->id)
        ->and(ChallengeParticipation::query()->where('user_id', $this->resident->id)->value('final_rank'))->toBe(1)
        ->and(ChallengeParticipation::query()->where('user_id', $runnerUp->id)->value('final_rank'))->toBe(2);
});

it('rewards contributors from the leading barangay', function () {
    $challenge = Challenge::factory()->forMunicipality($this->municipality)->active()->create([
        'scoring_method' => ScoringMethod::RankedBarangay,
        'target_value' => 1,
    ]);
    $otherBarangay = Barangay::factory()->create(['municipality_id' => $this->municipality->id]);
    $neighbour = User::factory()->community($this->municipality)->create();

    verifiedReport($this->resident, ['barangay_id' => $this->barangay->id]);
    verifiedReport($this->resident, ['barangay_id' => $this->barangay->id]);
    verifiedReport($neighbour, ['barangay_id' => $otherBarangay->id]);

    app(ChallengeLifecycleService::class)->apply($challenge, 'complete', $this->admin);

    expect(EcoPointTransaction::query()->where('challenge_id', $challenge->id)->pluck('user_id')->all())->toBe([$this->resident->id]);
});
