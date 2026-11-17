<?php

use App\Models\Badge;
use App\Models\ConcernCategory;
use App\Models\User;
use App\Services\ConcernWorkflowService;
use Illuminate\Support\Facades\Hash;

/*
| Form Requests authorize before they validate, exactly as the inline
| Gate checks did: an unauthorized request never learns which fields are
| invalid, and a report outside the user's jurisdiction stays a 404.
*/

beforeEach(function () {
    // Production bodies: no debug trace next to the message.
    config(['app.debug' => false]);

    ['municipality' => $this->municipality, 'office' => $this->office] = createTenant();
    ['office' => $this->foreignOffice] = createTenant();

    $this->resident = User::factory()->community($this->municipality)->create();
    $this->menroAdmin = User::factory()->menroAdmin($this->office)->create();
    $this->foreignAdmin = User::factory()->menroAdmin($this->foreignOffice)->create();

    $this->concern = app(ConcernWorkflowService::class)->submit($this->resident, [
        'municipality_id' => $this->municipality->id,
        'concern_category_id' => ConcernCategory::factory()->create()->id,
        'description' => 'Burning of mixed waste beside the creek every evening.',
        'latitude' => 12.97,
        'longitude' => 121.47,
    ]);
});

it('refuses platform administration with 403 before validating the body', function (string $route, array $parameters) {
    $this->actingAs($this->menroAdmin)
        ->postJson(route($route, $parameters), ['invalid' => true])
        ->assertForbidden()
        ->assertExactJson(['message' => 'This action is unauthorized.']);
})->with([
    'province' => ['api.admin.provinces.store', []],
    'district' => ['api.admin.districts.store', []],
    'municipality' => ['api.admin.municipalities.store', []],
    'category' => ['api.admin.categories.store', []],
    'badge' => ['api.admin.badges.store', []],
    'settings reset' => ['api.admin.settings.reset', []],
    'branding asset' => ['api.admin.settings.assets.store', ['slot' => 'primary_logo']],
]);

it('refuses office administration to residents with 403 before validating the body', function (string $route) {
    $this->actingAs($this->resident)
        ->postJson(route($route), [])
        ->assertForbidden()
        ->assertExactJson(['message' => 'This action is unauthorized.']);
})->with(['api.admin.users.store', 'api.admin.point-adjustments.store']);

it('keeps the custom denial message for barangays of another municipality', function () {
    $this->actingAs($this->foreignAdmin)
        ->postJson(route('api.admin.barangays.store', $this->municipality), [])
        ->assertForbidden()
        ->assertExactJson(['message' => 'You do not manage this municipality.']);
});

it('answers 404 for reports outside the jurisdiction, whatever the body', function (string $action) {
    $this->actingAs($this->foreignAdmin)
        ->postJson(route("api.menro.concerns.{$action}.store", $this->concern), [])
        ->assertNotFound()
        ->assertExactJson(['message' => 'Not found.']);
})->with(['transitions', 'assignments', 'responses', 'resolution', 'reopen']);

it('validates once the user is allowed to act', function () {
    $this->actingAs($this->menroAdmin)
        ->postJson(route('api.menro.concerns.assignments.store', $this->concern), [])
        ->assertUnprocessable()
        ->assertJsonValidationErrors(['assigned_to_id']);

    $admin = User::factory()->systemAdmin()->create();
    Badge::factory()->create(['name' => 'Taken']);

    $this->actingAs($admin)
        ->postJson(route('api.admin.badges.store'), ['name' => 'Taken'])
        ->assertUnprocessable()
        ->assertJsonValidationErrors(['name', 'description', 'criteria_type', 'threshold', 'is_active']);
});

it('refuses replacing records outside the administrator\'s scope before validating', function () {
    $foreignStaff = User::factory()->menroStaff($this->foreignOffice)->create();

    $this->actingAs($this->menroAdmin)
        ->putJson(route('api.admin.users.update', $foreignStaff), [])
        ->assertForbidden()
        ->assertExactJson(['message' => 'You are not allowed to manage this account.']);

    $this->actingAs($this->menroAdmin)
        ->putJson(route('api.menro.office.update', ['municipality_id' => $this->foreignOffice->municipality_id]), [])
        ->assertForbidden()
        ->assertExactJson(['message' => 'You do not have access to this municipality.']);

    $this->actingAs($this->menroAdmin)
        ->putJson(route('api.admin.badges.update', Badge::factory()->create()), [])
        ->assertForbidden();
});

describe('password change', function () {
    it('replaces the password when the current one is confirmed', function () {
        $user = User::factory()->create(['password' => 'old-password']);

        $this->actingAs($user)->putJson(route('api.profile.password'), [
            'current_password' => 'old-password',
            'password' => 'New!Passw0rd-2026',
            'password_confirmation' => 'New!Passw0rd-2026',
        ])->assertNoContent();

        expect(Hash::check('New!Passw0rd-2026', $user->fresh()->password))->toBeTrue();
    });

    it('rejects a wrong current password on its own', function () {
        $user = User::factory()->create(['password' => 'old-password']);

        $this->actingAs($user)->putJson(route('api.profile.password'), [
            'current_password' => 'wrong-password',
            'password' => 'New!Passw0rd-2026',
            'password_confirmation' => 'New!Passw0rd-2026',
        ])->assertUnprocessable()->assertExactJson([
            'message' => 'The current password is incorrect.',
            'errors' => ['current_password' => ['The current password is incorrect.']],
        ]);
    });

    it('reports field errors first, without checking the current password', function () {
        $user = User::factory()->create(['password' => 'old-password']);

        $this->actingAs($user)->putJson(route('api.profile.password'), [
            'current_password' => 'wrong-password',
            'password' => 'New!Passw0rd-2026',
            'password_confirmation' => 'different',
        ])->assertUnprocessable()
            ->assertJsonValidationErrors(['password'])
            ->assertJsonMissingValidationErrors(['current_password']);

        expect(Hash::check('old-password', $user->fresh()->password))->toBeTrue();
    });
});

it('hides another jurisdiction\'s report from a priority change, whatever the body', function () {
    $this->actingAs($this->foreignAdmin)
        ->patchJson(route('api.menro.concerns.update', $this->concern), ['priority' => 'urgent'])
        ->assertNotFound()
        ->assertExactJson(['message' => 'Not found.']);

    $this->actingAs($this->menroAdmin)
        ->patchJson(route('api.menro.concerns.update', $this->concern), ['priority' => 'urgent'])
        ->assertUnprocessable()
        ->assertJsonValidationErrors(['priority']);

    $this->actingAs($this->menroAdmin)
        ->patchJson(route('api.menro.concerns.update', $this->concern), ['priority' => 'high'])
        ->assertOk()
        ->assertJsonPath('data.priority', 'high');
});

it('requires the appearance field to be present, even when null', function () {
    $this->actingAs($this->resident)
        ->patchJson(route('api.profile.appearance'), [])
        ->assertUnprocessable()
        ->assertJsonValidationErrors(['appearance']);

    $this->actingAs($this->resident)
        ->patchJson(route('api.profile.appearance'), ['appearance' => null])
        ->assertOk();
});
