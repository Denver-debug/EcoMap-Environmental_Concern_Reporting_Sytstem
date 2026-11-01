<?php

use App\Enums\RoleSlug;
use App\Models\ActivityLog;
use App\Models\Municipality;
use App\Models\RoleAssignment;
use App\Models\User;

beforeEach(function () {
    ['municipality' => $this->municipality, 'office' => $this->office] = createTenant();
    ['office' => $this->foreignOffice] = createTenant();
    $this->systemAdmin = User::factory()->systemAdmin()->create();
    $this->menroAdmin = User::factory()->menroAdmin($this->office)->create();
});

function accountPayload(array $overrides = []): array
{
    return [
        'name' => 'Joel Mendoza',
        'email' => 'joel@example.org',
        'password' => 'secret-password',
        'role' => 'menro_staff',
        'menro_office_id' => test()->office->id,
        ...$overrides,
    ];
}

it('lets a system administrator create a MENRO administrator', function () {
    $this->actingAs($this->systemAdmin)->postJson(route('api.admin.users.store'), accountPayload(['role' => 'menro_admin']))
        ->assertCreated()
        ->assertJsonPath('data.roles.0.slug', 'menro_admin')
        ->assertJsonPath('data.municipality.id', $this->municipality->id);
});

it('lets a MENRO administrator create staff for their own office', function () {
    $this->actingAs($this->menroAdmin)->postJson(route('api.admin.users.store'), accountPayload())
        ->assertCreated()
        ->assertJsonPath('data.roles.0.slug', 'menro_staff');
});

it('prevents a MENRO administrator from escalating privileges', function (array $overrides) {
    $this->actingAs($this->menroAdmin)
        ->postJson(route('api.admin.users.store'), accountPayload($overrides))
        ->assertForbidden();

    expect(User::query()->where('email', 'joel@example.org')->exists())->toBeFalse();
})->with([
    'menro admin role' => [['role' => 'menro_admin']],
    'system admin role' => [['role' => 'system_admin', 'menro_office_id' => null]],
    'staff in another office' => [fn () => ['menro_office_id' => test()->foreignOffice->id]],
]);

it('prevents granting roles to existing users beyond the actor\'s authority', function () {
    $resident = User::factory()->community($this->municipality)->create();

    $this->actingAs($this->menroAdmin)->postJson(route('api.admin.users.roles.store', $resident), [
        'role' => 'system_admin',
    ])->assertForbidden();

    $this->actingAs($this->menroAdmin)->postJson(route('api.admin.users.roles.store', $resident), [
        'role' => 'menro_staff',
        'menro_office_id' => $this->office->id,
    ])->assertOk();

    expect($resident->fresh()->hasRole(RoleSlug::MenroStaff))->toBeTrue()
        ->and($resident->fresh()->hasRole(RoleSlug::SystemAdmin))->toBeFalse();
});

it('lets a system administrator create a community account in an active municipality', function () {
    $barangay = $this->municipality->barangays()->sole();

    $this->actingAs($this->systemAdmin)->postJson(route('api.admin.users.store'), accountPayload([
        'role' => 'community',
        'menro_office_id' => null,
        'municipality_id' => $this->municipality->id,
        'barangay_id' => $barangay->id,
    ]))->assertCreated()
        ->assertJsonPath('data.roles.0.slug', 'community')
        ->assertJsonPath('data.municipality.id', $this->municipality->id)
        ->assertJsonPath('data.barangay.id', $barangay->id);

    $resident = User::query()->where('email', 'joel@example.org')->sole();
    expect($resident->municipality_id)->toBe($this->municipality->id)
        ->and($resident->roleSlugs())->toBe([RoleSlug::Community]);
});

it('requires an active municipality for community accounts', function (?int $municipalityId) {
    $this->actingAs($this->systemAdmin)->postJson(route('api.admin.users.store'), accountPayload([
        'role' => 'community',
        'menro_office_id' => null,
        'municipality_id' => $municipalityId,
    ]))->assertUnprocessable()->assertJsonValidationErrors(['municipality_id']);

    expect(User::query()->where('email', 'joel@example.org')->exists())->toBeFalse();
})->with([
    'missing' => [null],
    'not onboarded' => [fn () => Municipality::factory()->inactive()->create()->id],
    'nonexistent' => [999_999],
]);

it('requires an office for office roles', function () {
    $this->actingAs($this->systemAdmin)->postJson(route('api.admin.users.store'), accountPayload(['menro_office_id' => null]))
        ->assertUnprocessable()
        ->assertJsonValidationErrors(['menro_office_id']);
});

it('lists only the MENRO administrator\'s office personnel', function () {
    $staff = User::factory()->menroStaff($this->office)->create();
    User::factory()->menroStaff($this->foreignOffice)->create();
    User::factory()->community($this->municipality)->create();

    $ids = collect($this->actingAs($this->menroAdmin)->getJson(route('api.admin.users.index'))->assertOk()->json('data'))->pluck('id');

    expect($ids->all())->toEqualCanonicalizing([$this->menroAdmin->id, $staff->id]);
});

it('lets a MENRO administrator suspend their own staff but not another administrator', function () {
    $staff = User::factory()->menroStaff($this->office)->create();
    $otherAdmin = User::factory()->menroAdmin($this->office)->create();

    $this->actingAs($this->menroAdmin)->putJson(route('api.admin.users.update', $staff), [
        'name' => $staff->name,
        'email' => $staff->email,
        'status' => 'suspended',
    ])->assertOk()->assertJsonPath('data.status', 'suspended');

    $this->actingAs($staff->fresh())->getJson(route('api.auth.me'))->assertForbidden();

    $this->actingAs($this->menroAdmin)->putJson(route('api.admin.users.update', $otherAdmin), [
        'name' => $otherAdmin->name,
        'email' => $otherAdmin->email,
        'status' => 'suspended',
    ])->assertForbidden();
});

it('refuses to let administrators suspend themselves', function () {
    $this->actingAs($this->systemAdmin)->putJson(route('api.admin.users.update', $this->systemAdmin), [
        'name' => $this->systemAdmin->name,
        'email' => $this->systemAdmin->email,
        'status' => 'suspended',
    ])->assertUnprocessable()->assertJsonValidationErrors(['status']);
});

it('refuses to remove the system administrator role from oneself', function () {
    $assignment = RoleAssignment::query()->where('user_id', $this->systemAdmin->id)->sole();

    $this->actingAs($this->systemAdmin)->deleteJson(route('api.admin.users.roles.destroy', [$this->systemAdmin, $assignment]))
        ->assertUnprocessable()
        ->assertJsonValidationErrors(['role']);
});

it('revokes a staff role and records the change', function () {
    $staff = User::factory()->menroStaff($this->office)->create();
    $assignment = RoleAssignment::query()->where('user_id', $staff->id)->sole();

    $this->actingAs($this->menroAdmin)->deleteJson(route('api.admin.users.roles.destroy', [$staff, $assignment]))->assertNoContent();

    expect($staff->fresh()->hasRole(RoleSlug::MenroStaff))->toBeFalse()
        ->and(ActivityLog::query()->where('action', 'role.revoked')->exists())->toBeTrue();
});

it('answers 404 when the role assignment belongs to another user', function () {
    $staff = User::factory()->menroStaff($this->office)->create();
    $other = User::factory()->menroStaff($this->office)->create();
    $assignment = RoleAssignment::query()->where('user_id', $other->id)->sole();

    foreach (['api.admin.users.roles.destroy', 'v1.api.admin.users.roles.destroy'] as $route) {
        $this->actingAs($this->menroAdmin)->deleteJson(route($route, [$staff, $assignment]))
            ->assertNotFound()
            ->assertExactJson(['message' => 'Not found.']);
    }

    expect($other->fresh()->hasRole(RoleSlug::MenroStaff))->toBeTrue();
});

it('returns 403 to community members', function () {
    $resident = User::factory()->community($this->municipality)->create();

    $this->actingAs($resident)->getJson(route('api.admin.users.index'))->assertForbidden();
});
