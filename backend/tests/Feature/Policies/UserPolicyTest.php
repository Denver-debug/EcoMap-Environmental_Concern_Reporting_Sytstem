<?php

use App\Models\Challenge;
use App\Models\ConcernEvidence;
use App\Models\EnvironmentalConcern;
use App\Models\User;
use App\Policies\V1\ChallengePolicy;
use App\Policies\V1\ConcernEvidencePolicy;
use App\Policies\V1\EnvironmentalConcernPolicy;
use App\Policies\V1\UserPolicy;
use Illuminate\Support\Facades\Gate;

it('registers every versioned policy for its model', function (string $model, string $policy) {
    expect(Gate::getPolicyFor($model))->toBeInstanceOf($policy);
})->with([
    [Challenge::class, ChallengePolicy::class],
    [ConcernEvidence::class, ConcernEvidencePolicy::class],
    [EnvironmentalConcern::class, EnvironmentalConcernPolicy::class],
    [User::class, UserPolicy::class],
]);

describe('managing accounts', function () {
    beforeEach(function () {
        ['office' => $this->office] = createTenant();
        ['office' => $this->foreignOffice] = createTenant();
        $this->menroAdmin = User::factory()->menroAdmin($this->office)->create();
    });

    it('lets system administrators manage anyone', function () {
        $systemAdmin = User::factory()->systemAdmin()->create();

        expect(Gate::forUser($systemAdmin)->allows('manage', $this->menroAdmin))->toBeTrue();
    });

    it('lets MENRO administrators manage only their own office staff', function () {
        $ownStaff = User::factory()->menroStaff($this->office)->create();
        $foreignStaff = User::factory()->menroStaff($this->foreignOffice)->create();

        $gate = Gate::forUser($this->menroAdmin);

        expect($gate->allows('manage', $ownStaff))->toBeTrue()
            ->and($gate->inspect('manage', $foreignStaff)->message())->toBe('You are not allowed to manage this account.');
    });

    it('denies residents with the generic message', function () {
        $resident = User::factory()->community()->create();

        expect(Gate::forUser($resident)->inspect('manage', $this->menroAdmin))
            ->allowed()->toBeFalse()
            ->message()->toBeNull();
    });

    it('guards the account detail endpoint with the policy', function () {
        $foreignStaff = User::factory()->menroStaff($this->foreignOffice)->create();
        $ownStaff = User::factory()->menroStaff($this->office)->create();

        $this->actingAs($this->menroAdmin)->getJson(route('api.admin.users.show', $foreignStaff))
            ->assertForbidden()
            ->assertJsonPath('message', 'You are not allowed to manage this account.');

        $this->actingAs($this->menroAdmin)->getJson(route('api.admin.users.show', $ownStaff))
            ->assertOk()
            ->assertJsonPath('data.id', $ownStaff->id);
    });
});
