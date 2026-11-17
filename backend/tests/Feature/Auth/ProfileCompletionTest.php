<?php

use App\Enums\RoleSlug;
use App\Models\Barangay;
use App\Models\User;
use Illuminate\Support\Facades\Hash;

beforeEach(function () {
    ['municipality' => $this->municipality, 'barangay' => $this->barangay] = createTenant();
});

/**
 * An account created through Google sign-in: no password, no municipality yet.
 */
function googleOnlyResident(): User
{
    $user = User::factory()->create(['password' => null, 'google_id' => 'google-123']);
    $user->assignRole(RoleSlug::Community);

    return $user;
}

it('marks a Google-only resident as needing a municipality', function () {
    $this->actingAs(googleOnlyResident())->getJson(route('api.auth.me'))
        ->assertOk()
        ->assertJsonPath('data.profile_complete', false)
        ->assertJsonPath('data.has_password', false)
        ->assertJsonPath('data.google_linked', true);
});

it('completes the profile with a municipality and barangay', function () {
    $user = googleOnlyResident();

    $this->actingAs($user)->putJson(route('api.profile.community'), [
        'municipality_id' => $this->municipality->id,
        'barangay_id' => $this->barangay->id,
        'phone' => '0917 123 4567',
    ])->assertOk()
        ->assertJsonPath('data.profile_complete', true)
        ->assertJsonPath('data.municipality.id', $this->municipality->id)
        ->assertJsonPath('data.barangay.id', $this->barangay->id);
});

it('requires a served municipality and one of its barangays', function () {
    $user = googleOnlyResident();

    $this->actingAs($user)->putJson(route('api.profile.community'), [])
        ->assertUnprocessable()->assertJsonValidationErrors(['municipality_id']);

    $this->actingAs($user)->putJson(route('api.profile.community'), [
        'municipality_id' => $this->municipality->id,
        'barangay_id' => Barangay::factory()->create()->id,
    ])->assertUnprocessable()->assertJsonValidationErrors(['barangay_id' => 'Choose a barangay within the selected municipality.']);
});

it('lets a Google-only account set a first password without a current one', function () {
    $user = googleOnlyResident();

    $this->actingAs($user)->putJson(route('api.profile.password'), [
        'password' => 'First!Passw0rd-2026',
        'password_confirmation' => 'First!Passw0rd-2026',
    ])->assertNoContent();

    expect(Hash::check('First!Passw0rd-2026', $user->fresh()->password))->toBeTrue();
});

it('still requires the current password to change an existing one', function () {
    $user = User::factory()->community($this->municipality)->create();

    $this->actingAs($user)->putJson(route('api.profile.password'), [
        'password' => 'Another!Passw0rd-2026',
        'password_confirmation' => 'Another!Passw0rd-2026',
    ])->assertUnprocessable()->assertJsonValidationErrors(['current_password']);
});

it('never signs a Google-only account in with an empty password', function () {
    $user = googleOnlyResident();

    $this->withHeaders(spaHeaders())->postJson(route('api.auth.login'), ['email' => $user->email, 'password' => ''])
        ->assertUnprocessable();
    $this->assertGuest('web');
});
