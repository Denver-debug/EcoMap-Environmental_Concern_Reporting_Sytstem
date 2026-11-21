<?php

use App\Enums\RoleSlug;
use App\Models\District;
use App\Models\User;
use App\Permissions\V1\Abilities;
use Illuminate\Support\Facades\Gate;

/**
 * The capability matrix the SPA and the gates both rely on.
 *
 * @return array<string, User>
 */
function usersByRole(): array
{
    ['office' => $office, 'municipality' => $municipality] = createTenant();
    $districtAdmin = User::factory()->create();
    $districtAdmin->assignRole(RoleSlug::DistrictAdmin, district: District::factory()->create());

    return [
        'system_admin' => User::factory()->systemAdmin()->create(),
        'district_admin' => $districtAdmin,
        'menro_admin' => User::factory()->menroAdmin($office)->create(),
        'menro_staff' => User::factory()->menroStaff($office)->create(),
        'community' => User::factory()->community($municipality)->create(),
    ];
}

it('grants each area ability to the documented roles', function () {
    $matrix = [
        Abilities::ManagePlatform => ['system_admin'],
        Abilities::ViewDistrict => ['system_admin', 'district_admin'],
        Abilities::AccessMenro => ['system_admin', 'menro_admin', 'menro_staff'],
        Abilities::ManageOffice => ['system_admin', 'menro_admin'],
        Abilities::ViewAnalytics => ['system_admin', 'district_admin', 'menro_admin', 'menro_staff'],
    ];

    foreach (usersByRole() as $role => $user) {
        foreach ($matrix as $ability => $roles) {
            expect(Gate::forUser($user)->allows($ability))->toBe(in_array($role, $roles, true), "{$role} / {$ability}");
        }
    }
});

it('sends the SPA the same ability flags, keys, and order as before', function () {
    $users = usersByRole();

    expect(Abilities::forUser($users['menro_admin']))->toBe([
        'manage_platform' => false,
        'view_district' => false,
        'access_menro' => true,
        'manage_office' => true,
        'manage_challenges' => true,
        'manage_events' => true,
        'view_analytics' => true,
        'moderate_gallery' => true,
        'represent_barangay' => false,
    ]);

    $this->actingAs($users['community'])->getJson(route('api.auth.me'))
        ->assertOk()
        ->assertJsonPath('data.abilities', [
            'manage_platform' => false,
            'view_district' => false,
            'access_menro' => false,
            'manage_office' => false,
            'manage_challenges' => false,
            'manage_events' => false,
            'view_analytics' => false,
            'moderate_gallery' => false,
            'represent_barangay' => false,
        ]);
});

it('treats an unknown ability as denied', function () {
    expect(Abilities::holds(User::factory()->systemAdmin()->create(), 'delete-everything'))->toBeFalse();
});
