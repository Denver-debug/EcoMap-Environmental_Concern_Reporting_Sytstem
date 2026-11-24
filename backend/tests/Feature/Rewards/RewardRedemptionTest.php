<?php

use App\Enums\PointTransactionType;
use App\Enums\RewardRedemptionStatus;
use App\Models\EcoPointTransaction;
use App\Models\Reward;
use App\Models\RewardRedemption;
use App\Models\User;
use App\Services\BadgeEvaluator;
use App\Services\PointLedger;
use Illuminate\Testing\TestResponse;

beforeEach(function () {
    ['municipality' => $this->municipality, 'barangay' => $this->barangay] = createTenant();
    ['municipality' => $this->foreignMunicipality] = createTenant();
    $this->resident = User::factory()->community($this->municipality, $this->barangay)->create();
    $this->reward = Reward::factory()->forMunicipality($this->municipality)->create(['cost' => 100]);
});

/**
 * Credit a resident with earned points, as a verified report would.
 */
function earnPoints(User $user, int $points): void
{
    app(PointLedger::class)->award($user, $points, PointTransactionType::ChallengeReward, 'Earned for a test', 'test:'.$user->id.':'.uniqid(), $user->municipality_id);
}

function redeem(User $user, Reward $reward): TestResponse
{
    return test()->actingAs($user)->postJson(route('api.rewards.redeem', $reward));
}

it('spends the cost and returns a claim code', function () {
    earnPoints($this->resident, 250);

    redeem($this->resident, $this->reward)
        ->assertCreated()
        ->assertJsonPath('data.status.value', 'pending')
        ->assertJsonPath('data.points', 100)
        ->assertJsonPath('data.reward.title', $this->reward->title)
        ->assertJsonPath('data.claim_code', fn ($code) => is_string($code) && strlen($code) === 8);

    $spend = EcoPointTransaction::query()->where('type', PointTransactionType::RewardRedeemed)->sole();
    expect($spend->points)->toBe(-100)
        ->and($spend->reward_redemption_id)->toBe(RewardRedemption::query()->sole()->id)
        ->and(app(PointLedger::class)->balance($this->resident))->toBe(150);
});

it('never lowers the level, badge progress, or leaderboard total', function () {
    earnPoints($this->resident, 250);
    redeem($this->resident, $this->reward)->assertCreated();

    expect(app(BadgeEvaluator::class)->metrics($this->resident->fresh())['points_earned'])->toBe(250);

    $this->actingAs($this->resident)->getJson(route('api.gamification.summary'))
        ->assertJsonPath('data.balance', 150)
        ->assertJsonPath('data.level.points', 250);

    $this->actingAs($this->resident)->getJson(route('api.leaderboard', ['period' => 'all']))
        ->assertJsonPath('data.me.points', 250);
});

it('refuses residents without enough points', function () {
    earnPoints($this->resident, 60);

    redeem($this->resident, $this->reward)
        ->assertUnprocessable()
        ->assertJsonPath('errors.reward.0', 'You need 40 more EcoPoints.');

    expect(RewardRedemption::query()->count())->toBe(0);
});

it('locks rewards above the resident level even when the balance covers them', function () {
    $reward = Reward::factory()->forMunicipality($this->municipality)->create(['cost' => 50, 'min_level' => 3]);
    earnPoints($this->resident, 150);

    redeem($this->resident, $reward)
        ->assertUnprocessable()
        ->assertJsonPath('errors.reward.0', 'Reach level 3 · Sapling to unlock this reward.');
});

it('honours the stock and frees a unit when a redemption is cancelled', function () {
    $this->reward->update(['stock' => 1]);
    $neighbour = User::factory()->community($this->municipality)->create();
    earnPoints($this->resident, 100);
    earnPoints($neighbour, 100);

    $redemption = redeem($this->resident, $this->reward)->assertCreated()->json('data.id');
    redeem($neighbour, $this->reward)
        ->assertUnprocessable()
        ->assertJsonPath('errors.reward.0', 'This reward is out of stock.');

    $this->actingAs($this->resident)->postJson(route('api.reward-redemptions.cancel', $redemption))->assertOk();

    redeem($neighbour, $this->reward)->assertCreated();
});

it('honours the per-resident limit', function () {
    earnPoints($this->resident, 500);

    redeem($this->resident, $this->reward)->assertCreated();
    redeem($this->resident, $this->reward)
        ->assertUnprocessable()
        ->assertJsonPath('errors.reward.0', 'You have already redeemed this reward.');
});

it('refuses inactive rewards and hides other municipalities\' rewards', function () {
    earnPoints($this->resident, 500);
    $foreign = Reward::factory()->forMunicipality($this->foreignMunicipality)->create();
    $inactive = Reward::factory()->forMunicipality($this->municipality)->create(['is_active' => false]);

    redeem($this->resident, $foreign)->assertNotFound();
    redeem($this->resident, $inactive)
        ->assertUnprocessable()
        ->assertJsonPath('errors.reward.0', 'This reward is no longer available.');
});

it('requires a verified email address', function () {
    $unverified = User::factory()->community($this->municipality)->unverified()->create();
    earnPoints($unverified, 500);

    redeem($unverified, $this->reward)->assertForbidden();
});

it('lists the catalog with what the resident can redeem', function () {
    earnPoints($this->resident, 120);
    $locked = Reward::factory()->forMunicipality($this->municipality)->create(['cost' => 80, 'min_level' => 2, 'title' => 'Mangrove seedlings']);
    Reward::factory()->forMunicipality($this->municipality)->create(['is_active' => false]);
    Reward::factory()->forMunicipality($this->municipality)->create(['available_until' => now()->subDay()]);
    Reward::factory()->forMunicipality($this->foreignMunicipality)->create();

    $this->actingAs($this->resident)->getJson(route('api.rewards.index'))
        ->assertOk()
        ->assertJsonCount(2, 'data')
        ->assertJsonPath('meta.balance', 120)
        ->assertJsonPath('meta.level.level', 2)
        ->assertJsonPath('data.0.id', $this->reward->id)
        ->assertJsonPath('data.0.can_redeem', true)
        ->assertJsonPath('data.1.id', $locked->id)
        ->assertJsonPath('data.1.locked', false)
        ->assertJsonPath('data.1.can_redeem', true);
});

it('lets a resident cancel their own pending redemption for a full refund', function () {
    earnPoints($this->resident, 100);
    $redemption = redeem($this->resident, $this->reward)->json('data.id');

    $this->actingAs($this->resident)->postJson(route('api.reward-redemptions.cancel', $redemption))
        ->assertOk()
        ->assertJsonPath('data.status.value', 'cancelled')
        ->assertJsonPath('data.cancelled_by_resident', true);

    $refund = EcoPointTransaction::query()->where('type', PointTransactionType::RewardRefunded)->sole();
    expect($refund->points)->toBe(100)
        ->and(app(PointLedger::class)->balance($this->resident))->toBe(100)
        // A refund is not points earned.
        ->and(app(BadgeEvaluator::class)->metrics($this->resident->fresh())['points_earned'])->toBe(100);

    $this->actingAs($this->resident)->postJson(route('api.reward-redemptions.cancel', $redemption))
        ->assertUnprocessable()
        ->assertJsonPath('errors.redemption.0', 'This redemption is already cancelled.');
});

it('keeps other residents out of a redemption', function () {
    earnPoints($this->resident, 100);
    $redemption = redeem($this->resident, $this->reward)->json('data.id');
    $other = User::factory()->community($this->municipality)->create();

    $this->actingAs($other)->postJson(route('api.reward-redemptions.cancel', $redemption))->assertNotFound();
    $this->actingAs($other)->getJson(route('api.reward-redemptions.index'))->assertJsonCount(0, 'data');
});

it('lists the resident\'s redemptions with codes, waiting ones first', function () {
    earnPoints($this->resident, 300);
    $second = Reward::factory()->forMunicipality($this->municipality)->create(['cost' => 50]);
    $first = redeem($this->resident, $this->reward)->json('data.id');
    $this->actingAs($this->resident)->postJson(route('api.reward-redemptions.cancel', $first))->assertOk();
    $waiting = redeem($this->resident, $second)->json('data.id');

    $this->actingAs($this->resident)->getJson(route('api.reward-redemptions.index'))
        ->assertOk()
        ->assertJsonCount(2, 'data')
        ->assertJsonPath('data.0.id', $waiting)
        ->assertJsonPath('data.0.status.value', RewardRedemptionStatus::Pending->value)
        ->assertJsonPath('data.0.claim_code', fn ($code) => is_string($code))
        ->assertJsonPath('data.0.permissions.can_cancel', true)
        ->assertJsonPath('data.1.permissions.can_cancel', false);
});
