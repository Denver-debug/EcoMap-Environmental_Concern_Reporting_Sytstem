<?php

use App\Models\ActivityLog;
use App\Models\User;
use App\Notifications\AccountSecurityNotice;
use App\Notifications\ConfirmNewEmail;
use App\Services\PasswordResetCodes;
use Illuminate\Auth\Notifications\VerifyEmail;
use Illuminate\Notifications\AnonymousNotifiable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Illuminate\Testing\TestResponse;
use Laravel\Socialite\Facades\Socialite;
use Laravel\Socialite\Two\User as SocialiteUser;

beforeEach(function () {
    Notification::fake();
    $this->withoutDefer();
    ['municipality' => $this->municipality, 'barangay' => $this->barangay] = createTenant();
});

/**
 * The API path and signed query from the confirmation email sent to $address.
 */
function emailChangeLink(string $address): string
{
    $url = null;

    Notification::assertSentOnDemand(ConfirmNewEmail::class, function (ConfirmNewEmail $notification, array $channels, AnonymousNotifiable $notifiable) use ($address, &$url) {
        if (($notifiable->routes['mail'] ?? null) !== $address) {
            return false;
        }

        $url = $notification->url;

        return true;
    });

    $segments = explode('/', trim((string) parse_url($url, PHP_URL_PATH), '/'));

    return '/api/auth/email/change/'.$segments[1].'/'.$segments[2].'?'.parse_url($url, PHP_URL_QUERY);
}

function requestEmailChange(User $user, string $email): TestResponse
{
    return test()->actingAs($user)->postJson(route('api.profile.email.store'), ['email' => $email]);
}

describe('changing the email address', function () {
    it('keeps the current address until the new one confirms, then tells the old one', function () {
        $user = User::factory()->community($this->municipality)->create(['email' => 'ana@example.com']);

        requestEmailChange($user, 'ana.reyes@example.com')
            ->assertStatus(202)
            ->assertJsonPath('data.email', 'ana@example.com')
            ->assertJsonPath('data.pending_email', 'ana.reyes@example.com');

        expect($user->fresh()->email)->toBe('ana@example.com');
        Notification::assertNotSentTo($user, AccountSecurityNotice::class);

        $this->app['auth']->forgetGuards();
        $this->postJson(emailChangeLink('ana.reyes@example.com'))->assertOk()->assertJsonPath('data.email', 'ana.reyes@example.com');

        $user->refresh();
        expect($user->email)->toBe('ana.reyes@example.com')
            ->and($user->pending_email)->toBeNull()
            ->and($user->hasVerifiedEmail())->toBeTrue();

        Notification::assertSentOnDemand(AccountSecurityNotice::class, fn (AccountSecurityNotice $notice, array $channels, AnonymousNotifiable $notifiable) => $notifiable->routes['mail'] === 'ana@example.com'
            && $notice->type === 'email_changed'
            && $notice->detail === 'ana.reyes@example.com');

        $log = ActivityLog::query()->where('action', 'user.email_changed')->sole();
        expect($log->properties)->toBe(['from' => 'ana@example.com', 'to' => 'ana.reyes@example.com']);
    });

    it('cannot park an account on someone else\'s address (regression: account takeover)', function () {
        // An attacker who also signs in with their own Google account.
        $attacker = User::factory()->community($this->municipality)->create(['email' => 'attacker@example.com', 'google_id' => 'google-attacker']);

        requestEmailChange($attacker, 'victim@example.com')->assertStatus(202);
        expect($attacker->fresh()->email)->toBe('attacker@example.com');
        $link = emailChangeLink('victim@example.com');

        // The real owner can still register the address...
        $this->app['auth']->forgetGuards();
        $this->postJson(route('api.auth.register'), [
            'name' => 'Victim',
            'email' => 'victim@example.com',
            'password' => strongPassword(),
            'password_confirmation' => strongPassword(),
            'municipality_id' => $this->municipality->id,
            'barangay_id' => $this->barangay->id,
        ])->assertCreated();

        // ...and the attacker's pending request can no longer take it.
        $this->app['auth']->forgetGuards();
        $this->postJson($link)->assertUnprocessable()->assertJsonValidationErrors('email');

        expect($attacker->fresh()->email)->toBe('attacker@example.com')
            ->and(User::query()->where('email', 'victim@example.com')->sole()->google_id)->toBeNull();
    });

    it('needs a recent sign-in or confirmation', function () {
        config(['auth.require_recent_confirmation' => true]);
        $user = User::factory()->create();

        requestEmailChange($user, 'new@example.com')->assertStatus(423);

        expect($user->fresh()->pending_email)->toBeNull();
        Notification::assertNothingSent();
    });

    it('refuses the current address and addresses already in use', function () {
        $user = User::factory()->create(['email' => 'ana@example.com']);
        User::factory()->create(['email' => 'taken@example.com']);

        requestEmailChange($user, 'ana@example.com')->assertUnprocessable()->assertJsonValidationErrors(['email' => 'This is already your email address.']);
        requestEmailChange($user, 'taken@example.com')->assertUnprocessable()->assertJsonValidationErrors('email');
    });

    it('accepts only the newest link, and none after cancelling', function () {
        $user = User::factory()->create();

        requestEmailChange($user, 'first@example.com')->assertStatus(202);
        $first = emailChangeLink('first@example.com');
        $this->travel(2)->minutes();
        requestEmailChange($user, 'second@example.com')->assertStatus(202);
        $second = emailChangeLink('second@example.com');

        $this->app['auth']->forgetGuards();
        $this->postJson($first)->assertForbidden();

        $this->actingAs($user)->deleteJson(route('api.profile.email.destroy'))->assertNoContent();
        $this->app['auth']->forgetGuards();
        $this->postJson($second)->assertForbidden();

        expect($user->fresh()->email)->not->toBeIn(['first@example.com', 'second@example.com']);
    });

    it('rejects a tampered link', function () {
        $user = User::factory()->create();
        requestEmailChange($user, 'new@example.com')->assertStatus(202);

        $this->app['auth']->forgetGuards();
        $this->postJson(str_replace('signature=', 'signature=0', emailChangeLink('new@example.com')))->assertForbidden();

        expect($user->fresh()->email)->not->toBe('new@example.com');
    });

    it('signs out other devices and retires reset codes sent to the old address', function () {
        config(['session.driver' => 'database']);
        $user = User::factory()->create(['email' => 'ana@example.com', 'remember_token' => 'old-token']);
        DB::table('sessions')->insert(['id' => 'old-phone', 'user_id' => $user->id, 'payload' => '', 'last_activity' => now()->timestamp]);
        app(PasswordResetCodes::class)->send($user);

        requestEmailChange($user, 'ana.reyes@example.com')->assertStatus(202);
        $this->app['auth']->forgetGuards();
        $this->postJson(emailChangeLink('ana.reyes@example.com'))->assertOk();

        expect($user->fresh()->remember_token)->not->toBe('old-token')
            ->and(DB::table('sessions')->where('id', 'old-phone')->exists())->toBeFalse()
            ->and(DB::table('password_reset_tokens')->where('email', 'ana@example.com')->exists())->toBeFalse();
    });
});

describe('administrators changing an address', function () {
    it('asks the new address to confirm and tells the old one', function () {
        $admin = User::factory()->systemAdmin()->create();
        $user = User::factory()->community($this->municipality)->create(['email' => 'ana@example.com']);

        $this->actingAs($admin)->putJson(route('api.admin.users.update', $user), [
            'name' => $user->name,
            'email' => 'ana.reyes@example.com',
            'status' => 'active',
            'municipality_id' => $this->municipality->id,
        ])->assertOk();

        $user->refresh();
        expect($user->email)->toBe('ana.reyes@example.com')->and($user->hasVerifiedEmail())->toBeFalse();
        Notification::assertSentTo($user, VerifyEmail::class);
        Notification::assertSentOnDemand(AccountSecurityNotice::class, fn (AccountSecurityNotice $notice, array $channels, AnonymousNotifiable $notifiable) => $notifiable->routes['mail'] === 'ana@example.com'
            && $notice->type === 'email_changed_by_admin');
    });
});

describe('Google sign-in', function () {
    it('can be removed when the account has a password', function () {
        $user = User::factory()->create(['google_id' => 'google-1']);

        $this->actingAs($user)->deleteJson(route('api.profile.google.destroy'))->assertOk()->assertJsonPath('data.google_linked', false);

        expect($user->fresh()->google_id)->toBeNull();
        Notification::assertSentTo($user, AccountSecurityNotice::class, fn (AccountSecurityNotice $notice) => $notice->type === 'google_unlinked');
    });

    it('stays when removing it would lock the account out', function () {
        $user = User::factory()->create(['google_id' => 'google-1', 'password' => null]);

        $this->actingAs($user)->deleteJson(route('api.profile.google.destroy'))
            ->assertUnprocessable()->assertJsonValidationErrors(['google' => 'Set a password first, so you can still sign in without Google.']);

        expect($user->fresh()->google_id)->toBe('google-1');
    });

    it('tells the owner when sign-in links Google to their account', function () {
        config(['services.google.client_id' => 'test-client', 'services.google.client_secret' => 'test-secret']);
        $user = User::factory()->create(['email' => 'ana@example.com']);
        $google = (new SocialiteUser)->setRaw(['sub' => 'google-1', 'email' => 'ana@example.com', 'email_verified' => true])
            ->map(['id' => 'google-1', 'name' => 'Ana', 'email' => 'ana@example.com', 'avatar' => null]);
        Socialite::shouldReceive('driver->user')->andReturn($google);

        $this->get(route('oauth.google.callback'))->assertRedirect();

        Notification::assertSentTo($user, AccountSecurityNotice::class, fn (AccountSecurityNotice $notice) => $notice->type === 'google_linked');
    });
});

describe('password notices', function () {
    it('emails the owner when the password changes', function () {
        $user = User::factory()->create();

        $this->actingAs($user)->putJson(route('api.profile.password'), [
            'current_password' => 'password',
            'password' => strongPassword(),
            'password_confirmation' => strongPassword(),
        ])->assertNoContent();

        Notification::assertSentTo($user, AccountSecurityNotice::class, fn (AccountSecurityNotice $notice) => $notice->type === 'password_changed');
    });
});
