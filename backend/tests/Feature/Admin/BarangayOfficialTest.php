<?php

use App\Enums\RoleSlug;
use App\Models\Barangay;
use App\Models\User;

/*
| Every barangay can have its own account (or several): a barangay
| official enters barangay contests, posts the barangay's clean-ups, and
| follows its standing. MENRO administrators create them for their own
| municipality; system administrators for any.
*/

beforeEach(function () {
    ['municipality' => $this->municipality, 'office' => $this->office, 'barangay' => $this->barangay] = createTenant();
    ['municipality' => $this->otherMunicipality, 'barangay' => $this->otherBarangay] = createTenant();
    $this->admin = User::factory()->menroAdmin($this->office)->create();
    $this->systemAdmin = User::factory()->systemAdmin()->create();
});

/**
 * @param  array<string, mixed>  $overrides
 * @return array<string, mixed>
 */
function barangayAccount(Barangay $barangay, array $overrides = []): array
{
    return [
        'name' => 'Barangay '.$barangay->name.' Council',
        'email' => 'council.'.$barangay->id.'@barangay.test',
        'role' => 'barangay_official',
        'municipality_id' => $barangay->municipality_id,
        'barangay_id' => $barangay->id,
        ...$overrides,
    ];
}

it('lets a MENRO administrator create the account of a barangay in their municipality', function () {
    $response = $this->actingAs($this->admin)->postJson(route('api.admin.users.store'), barangayAccount($this->barangay))
        ->assertCreated()
        ->assertJsonPath('data.barangay.id', $this->barangay->id);

    $official = User::query()->findOrFail($response->json('data.id'));
    expect($official->representedBarangayIds())->toBe([$this->barangay->id])
        ->and($official->isStaffMember())->toBeFalse();

    $this->actingAs($official)->getJson(route('api.auth.me'))
        ->assertOk()
        ->assertJsonPath('data.home', 'community')
        ->assertJsonPath('data.abilities.represent_barangay', true)
        ->assertJsonPath('data.represented_barangays.0.id', $this->barangay->id);
});

it('forbids MENRO administrators from creating accounts for another municipality\'s barangays', function () {
    $this->actingAs($this->admin)->postJson(route('api.admin.users.store'), barangayAccount($this->otherBarangay))->assertForbidden();

    expect(User::query()->where('email', 'council.'.$this->otherBarangay->id.'@barangay.test')->exists())->toBeFalse();
});

it('requires the barangay the account represents', function () {
    $this->actingAs($this->systemAdmin)->postJson(route('api.admin.users.store'), barangayAccount($this->barangay, ['barangay_id' => null]))
        ->assertUnprocessable()
        ->assertJsonValidationErrors(['barangay_id' => 'Choose the barangay this account represents.']);
});

it('grants the role only within the person\'s own municipality', function () {
    $resident = User::factory()->community($this->municipality)->create();
    $outsider = User::factory()->community($this->otherMunicipality)->create();

    $this->actingAs($this->admin)->postJson(route('api.admin.users.roles.store', $resident), ['role' => 'barangay_official', 'barangay_id' => $this->barangay->id])
        ->assertOk()
        ->assertJsonPath('data.roles.1.barangay.id', $this->barangay->id);

    $this->actingAs($this->systemAdmin)->postJson(route('api.admin.users.roles.store', $outsider), ['role' => 'barangay_official', 'barangay_id' => $this->barangay->id])
        ->assertUnprocessable()
        ->assertJsonValidationErrors(['barangay_id' => 'A barangay official must belong to the municipality of the barangay they represent.']);
});

it('lets one person represent the same barangay once, and several barangays', function () {
    $official = User::factory()->barangayOfficial($this->barangay)->create();
    $neighboring = Barangay::factory()->create(['municipality_id' => $this->municipality->id]);

    $official->assignRole(RoleSlug::BarangayOfficial, barangay: $this->barangay);
    $official->assignRole(RoleSlug::BarangayOfficial, barangay: $neighboring);

    expect($official->fresh()->representedBarangayIds())->toEqualCanonicalizing([$this->barangay->id, $neighboring->id]);
});

it('lets the MENRO administrator list and manage their municipality\'s barangay accounts, but no others', function () {
    $mine = User::factory()->barangayOfficial($this->barangay)->create();
    $theirs = User::factory()->barangayOfficial($this->otherBarangay)->create();

    $this->actingAs($this->admin)->getJson(route('api.admin.users.index', ['role' => 'barangay_official']))
        ->assertOk()
        ->assertJsonPath('data.*.id', [$mine->id]);
    $this->actingAs($this->admin)->getJson(route('api.admin.users.show', $mine))->assertOk();
    $this->actingAs($this->admin)->getJson(route('api.admin.users.show', $theirs))->assertForbidden();
});

it('shows each barangay\'s accounts to its MENRO administrators', function () {
    $official = User::factory()->barangayOfficial($this->barangay)->create();

    $this->actingAs($this->admin)->getJson(route('api.admin.barangays.index', $this->municipality))
        ->assertOk()
        ->assertJsonPath('data.0.officials.0.id', $official->id)
        ->assertJsonPath('data.0.officials.0.invitation_pending', false);
});

it('forbids MENRO staff from creating barangay accounts', function () {
    $staff = User::factory()->menroStaff($this->office)->create();

    $this->actingAs($staff)->postJson(route('api.admin.users.store'), barangayAccount($this->barangay))->assertForbidden();
});

it('lets the MENRO administrator revoke a barangay official role of their municipality only', function () {
    $mine = User::factory()->barangayOfficial($this->barangay)->create();
    $theirs = User::factory()->barangayOfficial($this->otherBarangay)->create();
    $assignment = fn (User $user) => $user->roleAssignments()->whereNotNull('barangay_id')->value('id');

    $this->actingAs($this->admin)->deleteJson(route('api.admin.users.roles.destroy', [$theirs, $assignment($theirs)]))->assertForbidden();
    $this->actingAs($this->admin)->deleteJson(route('api.admin.users.roles.destroy', [$mine, $assignment($mine)]))->assertNoContent();

    expect($mine->fresh()->representedBarangayIds())->toBe([]);
});
