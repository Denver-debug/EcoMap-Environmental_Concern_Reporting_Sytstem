<?php

use App\Models\ConcernAssignment;
use App\Models\District;
use App\Models\EnvironmentalConcern;
use App\Models\User;

beforeEach(function () {
    ['municipality' => $this->municipality, 'office' => $this->office] = createTenant();
    ['office' => $this->otherOffice] = createTenant();

    $this->reporter = User::factory()->community($this->municipality)->create();
    $this->concern = EnvironmentalConcern::factory()->inMunicipality($this->municipality)->reportedBy($this->reporter)->create();
});

function abilitiesOf(User $user, EnvironmentalConcern $concern): array
{
    return collect(['view', 'viewInternal', 'viewReporterContact', 'manage', 'respond'])
        ->mapWithKeys(fn (string $ability) => [$ability => $user->can($ability, $concern)])
        ->all();
}

test('the reporter may only view their own report', function () {
    expect(abilitiesOf($this->reporter, $this->concern))->toBe([
        'view' => true, 'viewInternal' => false, 'viewReporterContact' => false, 'manage' => false, 'respond' => false,
    ]);
});

test('another community member has no access', function () {
    $neighbour = User::factory()->community($this->municipality)->create();

    expect(abilitiesOf($neighbour, $this->concern))->toBe([
        'view' => false, 'viewInternal' => false, 'viewReporterContact' => false, 'manage' => false, 'respond' => false,
    ]);
});

test('the municipality MENRO administrator has full access', function () {
    $admin = User::factory()->menroAdmin($this->office)->create();

    expect(abilitiesOf($admin, $this->concern))->toBe([
        'view' => true, 'viewInternal' => true, 'viewReporterContact' => true, 'manage' => true, 'respond' => true,
    ]);
});

test('a MENRO administrator of another municipality has no access', function () {
    $foreignAdmin = User::factory()->menroAdmin($this->otherOffice)->create();

    expect(abilitiesOf($foreignAdmin, $this->concern))->toBe([
        'view' => false, 'viewInternal' => false, 'viewReporterContact' => false, 'manage' => false, 'respond' => false,
    ]);
});

test('the assigned staff member may view and respond but not manage', function () {
    $staff = User::factory()->menroStaff($this->office)->create();
    $this->concern->forceFill(['assigned_to_id' => $staff->id])->save();

    expect(abilitiesOf($staff, $this->concern))->toBe([
        'view' => true, 'viewInternal' => true, 'viewReporterContact' => false, 'manage' => false, 'respond' => true,
    ]);
});

test('unassigned staff of the same office have no access', function () {
    $staff = User::factory()->menroStaff($this->office)->create();

    expect(abilitiesOf($staff, $this->concern))->toBe([
        'view' => false, 'viewInternal' => false, 'viewReporterContact' => false, 'manage' => false, 'respond' => false,
    ]);
});

test('previously assigned staff keep read access but may no longer respond', function () {
    $staff = User::factory()->menroStaff($this->office)->create();
    ConcernAssignment::query()->create([
        'environmental_concern_id' => $this->concern->id,
        'assigned_to_id' => $staff->id,
        'assigned_at' => now()->subDay(),
        'ended_at' => now(),
    ]);

    expect(abilitiesOf($staff, $this->concern))->toBe([
        'view' => true, 'viewInternal' => true, 'viewReporterContact' => false, 'manage' => false, 'respond' => false,
    ]);
});

test('a district administrator has no access to individual reports', function () {
    $district = District::factory()->create();
    $this->municipality->forceFill(['province_id' => $district->province_id, 'district_id' => $district->id])->save();
    $districtAdmin = User::factory()->districtAdmin($district)->create();

    expect(abilitiesOf($districtAdmin, $this->concern))->toBe([
        'view' => false, 'viewInternal' => false, 'viewReporterContact' => false, 'manage' => false, 'respond' => false,
    ]);
});

test('a system administrator has full access', function () {
    $systemAdmin = User::factory()->systemAdmin()->create();

    expect(abilitiesOf($systemAdmin, $this->concern))->toBe([
        'view' => true, 'viewInternal' => true, 'viewReporterContact' => true, 'manage' => true, 'respond' => true,
    ]);
});

it('scopes report queries to the same records the policy allows', function () {
    $staff = User::factory()->menroStaff($this->office)->create();
    $assigned = EnvironmentalConcern::factory()->inMunicipality($this->municipality)->create(['assigned_to_id' => $staff->id]);
    $foreign = EnvironmentalConcern::factory()->inMunicipality($this->otherOffice->municipality)->create();
    $admin = User::factory()->menroAdmin($this->office)->create();

    expect(EnvironmentalConcern::query()->visibleTo($this->reporter)->pluck('id')->all())->toBe([$this->concern->id])
        ->and(EnvironmentalConcern::query()->visibleTo($staff)->pluck('id')->all())->toBe([$assigned->id])
        ->and(EnvironmentalConcern::query()->visibleTo($admin)->pluck('id')->all())->toEqualCanonicalizing([$this->concern->id, $assigned->id])
        ->and(EnvironmentalConcern::query()->visibleTo($admin)->pluck('id')->all())->not->toContain($foreign->id);
});
