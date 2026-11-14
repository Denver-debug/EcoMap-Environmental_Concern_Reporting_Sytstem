<?php

use App\Models\User;
use App\Notifications\AccountInvitation;
use App\Notifications\PasswordResetCode;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Notification;
use Illuminate\Testing\TestResponse;

beforeEach(function () {
    Notification::fake();
    $this->withoutDefer();
    ['municipality' => $this->municipality, 'office' => $this->office] = createTenant();
    $this->admin = User::factory()->systemAdmin()->create();
});

function inviteStaff(array $overrides = []): TestResponse
{
    return test()->actingAs(test()->admin)->postJson(route('api.admin.users.store'), [
        'name' => 'Joel Mendoza',
        'email' => 'joel@example.org',
        'role' => 'menro_staff',
        'menro_office_id' => test()->office->id,
        ...$overrides,
    ]);
}

/**
 * The API path (with its signed query) from the latest invitation to the user.
 */
function invitationLink(User $user): string
{
    $url = null;

    Notification::assertSentTo($user, AccountInvitation::class, function (AccountInvitation $notification) use (&$url) {
        $url = $notification->url;

        return true;
    });

    $segments = explode('/', trim((string) parse_url($url, PHP_URL_PATH), '/'));

    return '/api/auth/invitation/'.$segments[1].'/'.$segments[2].'?'.parse_url($url, PHP_URL_QUERY);
}

function acceptInvitation(string $link, string $password): TestResponse
{
    app('auth')->forgetGuards();

    return test()->withHeaders(spaHeaders())->postJson($link, ['password' => $password, 'password_confirmation' => $password]);
}

it('creates the account without a password and emails an invitation', function () {
    inviteStaff()->assertCreated()
        ->assertJsonPath('data.invitation_pending', true)
        ->assertJsonPath('data.email_verified', false);

    $user = User::query()->where('email', 'joel@example.org')->sole();
    expect($user->password)->toBeNull();

    $link = invitationLink($user);
    expect($link)->toContain('signature=');
});

it('refuses a password chosen by the administrator', function () {
    inviteStaff(['password' => strongPassword()])
        ->assertUnprocessable()
        ->assertJsonValidationErrors(['password' => 'Administrators do not choose passwords. The person sets their own from the invitation email.']);

    $user = User::factory()->create();
    $this->actingAs($this->admin)->putJson(route('api.admin.users.update', $user), [
        'name' => $user->name, 'email' => $user->email, 'status' => 'active', 'password' => strongPassword(),
    ])->assertUnprocessable()->assertJsonValidationErrors('password');
});

it('lets the person choose a password once, which confirms the address and signs them in', function () {
    inviteStaff()->assertCreated();
    $user = User::query()->where('email', 'joel@example.org')->sole();
    $link = invitationLink($user);

    $this->getJson($link)->assertOk()->assertJsonPath('data.name', 'Joel Mendoza')->assertJsonPath('data.accepted', false);

    acceptInvitation($link, 'weak')->assertUnprocessable()->assertJsonValidationErrors('password');
    acceptInvitation($link, strongPassword())->assertOk()->assertJsonPath('data.email', 'joel@example.org');

    $user->refresh();
    expect(Hash::check(strongPassword(), $user->password))->toBeTrue()
        ->and($user->hasVerifiedEmail())->toBeTrue();
    $this->assertAuthenticatedAs($user, 'web');

    acceptInvitation($link, 'Another!Passw0rd-2026')->assertForbidden();
    expect(Hash::check(strongPassword(), $user->fresh()->password))->toBeTrue();
});

it('rejects tampered and expired links', function () {
    inviteStaff()->assertCreated();
    $user = User::query()->where('email', 'joel@example.org')->sole();
    $link = invitationLink($user);

    acceptInvitation(str_replace('signature=', 'signature=0', $link), strongPassword())->assertForbidden();

    $this->travel(73)->hours();
    acceptInvitation($link, strongPassword())->assertForbidden();

    expect($user->fresh()->password)->toBeNull();
});

it('stops an old link working once the address is corrected, and invites the new address', function () {
    inviteStaff()->assertCreated();
    $user = User::query()->where('email', 'joel@example.org')->sole();
    $old = invitationLink($user);

    $this->actingAs($this->admin)->putJson(route('api.admin.users.update', $user), [
        'name' => $user->name, 'email' => 'joel.mendoza@example.org', 'status' => 'active', 'municipality_id' => $this->municipality->id,
    ])->assertOk();

    acceptInvitation($old, strongPassword())->assertForbidden();
    Notification::assertSentToTimes($user->fresh(), AccountInvitation::class, 2);
});

it('resends an invitation, but only while it is pending', function () {
    inviteStaff()->assertCreated();
    $user = User::query()->where('email', 'joel@example.org')->sole();

    $this->actingAs($this->admin)->postJson(route('api.admin.users.invitation.store', $user))->assertStatus(202);
    Notification::assertSentToTimes($user, AccountInvitation::class, 2);

    acceptInvitation(invitationLink($user), strongPassword())->assertOk();

    // A fresh client: not the invited person's browser session.
    $this->flushHeaders();
    app('auth')->forgetGuards();
    $this->actingAs($this->admin)->postJson(route('api.admin.users.invitation.store', $user))->assertUnprocessable();
});

it('sends a password reset email instead of setting a password', function () {
    $user = User::factory()->community($this->municipality)->create();

    $this->actingAs($this->admin)->postJson(route('api.admin.users.password-reset.store', $user))
        ->assertStatus(202)
        ->assertJsonPath('message', "We emailed {$user->email} a code to choose a new password.");

    Notification::assertSentTo($user, PasswordResetCode::class);
    expect(Hash::check('password', $user->fresh()->password))->toBeTrue();
});

it('lets MENRO administrators act only on their own staff', function () {
    $menroAdmin = User::factory()->menroAdmin($this->office)->create();
    ['office' => $otherOffice] = createTenant();
    $foreign = User::factory()->menroStaff($otherOffice)->create();

    $this->actingAs($menroAdmin)->postJson(route('api.admin.users.password-reset.store', $foreign))->assertForbidden();
    Notification::assertNothingSent();
});
