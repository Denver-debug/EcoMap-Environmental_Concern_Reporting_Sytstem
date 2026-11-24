<?php

use App\Enums\PointTransactionType;
use App\Models\Reward;
use App\Models\RewardRedemption;
use App\Models\User;
use App\Notifications\RewardClaimed;
use App\Notifications\RewardRedemptionCancelled;
use App\Services\PointLedger;
use Illuminate\Support\Facades\Notification;

beforeEach(function () {
    ['municipality' => $this->municipality, 'office' => $this->office] = createTenant();
    ['municipality' => $this->foreignMunicipality, 'office' => $this->foreignOffice] = createTenant();
    $this->menroAdmin = User::factory()->menroAdmin($this->office)->create();
    $this->menroStaff = User::factory()->menroStaff($this->office)->create();
    $this->resident = User::factory()->community($this->municipality)->create();
    $this->reward = Reward::factory()->forMunicipality($this->municipality)->create(['cost' => 100, 'stock' => 5]);
});

function rewardPayload(array $overrides = []): array
{
    return [
        'title' => 'Narra seedling',
        'description' => 'A native tree seedling for your yard or barangay plaza.',
        'kind' => 'plants',
        'municipality_id' => test()->municipality->id,
        'cost' => 150,
        'min_level' => 2,
        'stock' => 50,
        'per_user_limit' => 2,
        'claim_instructions' => 'Collect at the MENRO nursery, weekdays 8 AM to 4 PM.',
        'is_active' => true,
        ...$overrides,
    ];
}

/**
 * A pending redemption made through the API, with its claim code.
 */
function pendingRedemption(User $resident, Reward $reward): RewardRedemption
{
    app(PointLedger::class)->award($resident, $reward->cost, PointTransactionType::ChallengeReward, 'Earned for a test', 'test:'.$resident->id.':'.uniqid(), $resident->municipality_id);
    $id = test()->actingAs($resident)->postJson(route('api.rewards.redeem', $reward))->assertCreated()->json('data.id');

    return RewardRedemption::query()->findOrFail($id);
}

describe('catalog', function () {
    it('lets a MENRO administrator add a reward for their municipality', function () {
        $this->actingAs($this->menroAdmin)->postJson(route('api.manage.rewards.store'), rewardPayload())
            ->assertCreated()
            ->assertJsonPath('data.title', 'Narra seedling')
            ->assertJsonPath('data.kind.value', 'plants')
            ->assertJsonPath('data.min_level_name', 'Sprout')
            ->assertJsonPath('data.remaining', 50)
            ->assertJsonPath('data.permissions.can_manage', true);
    });

    it('keeps staff and other offices out of the catalog editor', function () {
        $this->actingAs($this->menroStaff)->postJson(route('api.manage.rewards.store'), rewardPayload())->assertForbidden();

        $foreignAdmin = User::factory()->menroAdmin($this->foreignOffice)->create();
        $this->actingAs($foreignAdmin)->postJson(route('api.manage.rewards.store'), rewardPayload())->assertForbidden();
        $this->actingAs($foreignAdmin)->putJson(route('api.manage.rewards.update', $this->reward), rewardPayload())->assertForbidden();
        $this->actingAs($this->resident)->getJson(route('api.manage.rewards.index'))->assertForbidden();
    });

    it('lists only the office\'s own rewards', function () {
        Reward::factory()->forMunicipality($this->foreignMunicipality)->create();

        $this->actingAs($this->menroStaff)->getJson(route('api.manage.rewards.index'))
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.id', $this->reward->id);
    });

    it('refuses stock below what was already redeemed', function () {
        pendingRedemption($this->resident, $this->reward);
        pendingRedemption(User::factory()->community($this->municipality)->create(), $this->reward);

        $this->actingAs($this->menroAdmin)->putJson(route('api.manage.rewards.update', $this->reward), rewardPayload(['stock' => 1]))
            ->assertUnprocessable()
            ->assertJsonPath('errors.stock.0', '2 already redeemed. Stock cannot go below that.');

        $this->actingAs($this->menroAdmin)->putJson(route('api.manage.rewards.update', $this->reward), rewardPayload(['stock' => 2, 'cost' => 300]))
            ->assertOk()
            ->assertJsonPath('data.remaining', 0)
            ->assertJsonPath('data.pending_count', 2);

        // Existing redemptions keep the cost they were redeemed for.
        expect(RewardRedemption::query()->pluck('points')->unique()->all())->toBe([100]);
    });
});

describe('hand-over', function () {
    it('claims a redemption by its scanned code once and tells the resident', function () {
        $redemption = pendingRedemption($this->resident, $this->reward);
        Notification::fake();
        $scanned = 'ecomap:reward:'.strtolower(substr($redemption->claim_code, 0, 4).'-'.substr($redemption->claim_code, 4));

        $this->actingAs($this->menroStaff)->postJson(route('api.manage.reward-redemptions.claims.store'), ['code' => $scanned])
            ->assertOk()
            ->assertJsonPath('data.already_claimed', false)
            ->assertJsonPath('data.redemption.status.value', 'claimed')
            ->assertJsonPath('data.redemption.user.name', $this->resident->name)
            ->assertJsonPath('data.redemption.claimed_by', $this->menroStaff->name)
            ->assertJsonMissingPath('data.redemption.claim_code');

        $this->actingAs($this->menroStaff)->postJson(route('api.manage.reward-redemptions.claims.store'), ['redemption_id' => $redemption->id])
            ->assertOk()
            ->assertJsonPath('data.already_claimed', true);

        Notification::assertSentToTimes($this->resident, RewardClaimed::class, 1);

        $this->actingAs($this->resident)->postJson(route('api.reward-redemptions.cancel', $redemption))
            ->assertUnprocessable()
            ->assertJsonPath('errors.redemption.0', 'This reward was already handed over.');
    });

    it('treats another municipality\'s codes as unknown', function () {
        $redemption = pendingRedemption($this->resident, $this->reward);
        $foreignStaff = User::factory()->menroStaff($this->foreignOffice)->create();

        $this->actingAs($foreignStaff)->postJson(route('api.manage.reward-redemptions.claims.store'), ['code' => $redemption->claim_code])
            ->assertUnprocessable()
            ->assertJsonPath('errors.code.0', 'No redemption matches this code.');
    });

    it('does not let staff hand a reward to themselves or claim a cancelled one', function () {
        // Staff who live in the municipality can redeem like any resident.
        $this->menroStaff->forceFill(['municipality_id' => $this->municipality->id])->save();
        $own = pendingRedemption($this->menroStaff, $this->reward);

        $this->actingAs($this->menroStaff)->postJson(route('api.manage.reward-redemptions.claims.store'), ['code' => $own->claim_code])
            ->assertUnprocessable()
            ->assertJsonPath('errors.code.0', 'Ask another MENRO staff member to hand over your reward.');

        $redemption = pendingRedemption($this->resident, $this->reward);
        $this->actingAs($this->resident)->postJson(route('api.reward-redemptions.cancel', $redemption))->assertOk();

        $this->actingAs($this->menroStaff)->postJson(route('api.manage.reward-redemptions.claims.store'), ['code' => $redemption->claim_code])
            ->assertUnprocessable()
            ->assertJsonPath('errors.code.0', 'This redemption was cancelled and its points refunded.');
    });

    it('lists waiting redemptions with full names for staff', function () {
        pendingRedemption($this->resident, $this->reward);

        $this->actingAs($this->menroStaff)->getJson(route('api.manage.reward-redemptions.index', ['status' => 'pending']))
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.user.name', $this->resident->name)
            ->assertJsonPath('data.0.permissions.can_cancel', false)
            ->assertJsonMissingPath('data.0.claim_code');

        $this->actingAs($this->menroAdmin)->getJson(route('api.manage.reward-redemptions.index'))
            ->assertJsonPath('data.0.permissions.can_cancel', true);
    });
});

describe('cancellation', function () {
    it('lets an administrator cancel with a reason, refunding the resident', function () {
        $redemption = pendingRedemption($this->resident, $this->reward);
        Notification::fake();

        $this->actingAs($this->menroAdmin)->postJson(route('api.manage.reward-redemptions.cancel', $redemption), [])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['reason']);

        $this->actingAs($this->menroAdmin)->postJson(route('api.manage.reward-redemptions.cancel', $redemption), ['reason' => 'The seedlings did not survive the typhoon'])
            ->assertOk()
            ->assertJsonPath('data.status.value', 'cancelled')
            ->assertJsonPath('data.cancelled_by_resident', false)
            ->assertJsonPath('data.cancellation_reason', 'The seedlings did not survive the typhoon');

        expect(app(PointLedger::class)->balance($this->resident))->toBe(100);
        Notification::assertSentTo($this->resident, RewardRedemptionCancelled::class, fn ($notification) => str_contains($notification->toArray($this->resident)['body'], 'typhoon. Your 100 EcoPoints were refunded.'));
    });

    it('keeps staff from cancelling redemptions', function () {
        $redemption = pendingRedemption($this->resident, $this->reward);

        $this->actingAs($this->menroStaff)->postJson(route('api.manage.reward-redemptions.cancel', $redemption), ['reason' => 'No'])->assertForbidden();
    });
});
