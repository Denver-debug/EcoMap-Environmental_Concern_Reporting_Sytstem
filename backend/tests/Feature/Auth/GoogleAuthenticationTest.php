<?php

use App\Enums\RoleSlug;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Laravel\Socialite\Facades\Socialite;
use Laravel\Socialite\Two\InvalidStateException;
use Laravel\Socialite\Two\User as SocialiteUser;

beforeEach(function () {
    config([
        'services.google.client_id' => 'test-client',
        'services.google.client_secret' => 'test-secret',
        'ecomap.frontend_url' => 'http://localhost:5173',
    ]);
});

/**
 * Makes Google's callback report this account.
 */
function googleReturns(string $email, bool $verified = true, string $id = 'google-123'): void
{
    $user = (new SocialiteUser)->setRaw(['sub' => $id, 'email' => $email, 'email_verified' => $verified])->map([
        'id' => $id,
        'name' => 'Ana Reyes',
        'email' => $email,
        'avatar' => 'https://lh3.googleusercontent.com/a/photo',
    ]);

    Socialite::shouldReceive('driver->user')->andReturn($user);
}

it('creates a verified community account without a password and asks for a municipality', function () {
    googleReturns('ana@example.com');

    $this->get(route('oauth.google.callback', ['state' => 'x', 'code' => 'y']))
        ->assertRedirect('http://localhost:5173/welcome');

    $user = User::query()->where('email', 'ana@example.com')->sole();
    expect($user->google_id)->toBe('google-123')
        ->and($user->password)->toBeNull()
        ->and($user->hasVerifiedEmail())->toBeTrue()
        ->and($user->hasRole(RoleSlug::Community))->toBeTrue()
        ->and($user->hasCompleteProfile())->toBeFalse();
    $this->assertAuthenticatedAs($user, 'web');
});

it('signs in an account that already has a municipality', function () {
    ['municipality' => $municipality] = createTenant();
    $user = User::factory()->community($municipality)->create(['google_id' => 'google-123']);
    googleReturns($user->email);

    $this->get(route('oauth.google.callback'))->assertRedirect('http://localhost:5173/');

    $this->assertAuthenticatedAs($user, 'web');
});

it('links Google to an existing account with the same verified address', function () {
    $user = User::factory()->create(['email' => 'ana@example.com']);
    googleReturns('ANA@example.com');

    $this->get(route('oauth.google.callback'))->assertRedirect();

    $user->refresh();
    expect($user->google_id)->toBe('google-123')
        ->and($user->password)->not->toBeNull();
    $this->assertAuthenticatedAs($user, 'web');
});

it('removes the password and sessions of an unverified account it takes over', function () {
    $squatter = User::factory()->unverified()->create(['email' => 'ana@example.com', 'remember_token' => 'old-token']);
    DB::table('sessions')->insert(['id' => 'squatter', 'user_id' => $squatter->id, 'payload' => '', 'last_activity' => now()->timestamp]);
    config(['session.driver' => 'database']);
    googleReturns('ana@example.com');

    $this->get(route('oauth.google.callback'))->assertRedirect();

    $squatter->refresh();
    expect($squatter->password)->toBeNull()
        ->and($squatter->remember_token)->not->toBe('old-token')
        ->and($squatter->hasVerifiedEmail())->toBeTrue()
        ->and(DB::table('sessions')->where('id', 'squatter')->exists())->toBeFalse();
});

it('refuses an address Google has not verified', function () {
    User::factory()->create(['email' => 'ana@example.com']);
    googleReturns('ana@example.com', verified: false);

    $this->get(route('oauth.google.callback'))
        ->assertRedirect('http://localhost:5173/login?error=google_email_unverified');

    expect(User::query()->where('email', 'ana@example.com')->sole()->google_id)->toBeNull();
    $this->assertGuest('web');
});

it('refuses suspended accounts', function () {
    $user = User::factory()->suspended()->create(['google_id' => 'google-123']);
    googleReturns($user->email);

    $this->get(route('oauth.google.callback'))
        ->assertRedirect('http://localhost:5173/login?error=account_suspended');

    $this->assertGuest('web');
});

it('returns to sign-in when Google reports a problem', function () {
    Socialite::shouldReceive('driver->user')->andThrow(new InvalidStateException);

    $this->get(route('oauth.google.callback'))->assertRedirect('http://localhost:5173/login?error=google_failed');
    $this->get(route('oauth.google.callback', ['error' => 'access_denied']))->assertRedirect('http://localhost:5173/login?error=google_cancelled');
});

it('is unavailable until Google credentials are configured', function () {
    config(['services.google.client_id' => null]);

    $this->get(route('oauth.google.redirect'))->assertRedirect('http://localhost:5173/login?error=google_unavailable');
    $this->getJson(route('api.settings.public'))->assertOk()->assertJsonPath('data.auth.google', false);
});

it('sends the browser to Google and keeps only a local return path', function () {
    $this->get(route('oauth.google.redirect', ['redirect' => '//evil.example/steal']))
        ->assertRedirectContains('accounts.google.com')
        ->assertSessionMissing('oauth.intended');

    $this->get(route('oauth.google.redirect', ['redirect' => '/app/reports']))
        ->assertSessionHas('oauth.intended', '/app/reports');
});
