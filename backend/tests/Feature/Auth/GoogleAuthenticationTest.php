<?php

use App\Enums\RoleSlug;
use App\Exceptions\GoogleSignInRefused;
use App\Models\User;
use App\Services\FirebaseTokens;
use Illuminate\Support\Facades\DB;
use Illuminate\Testing\TestResponse;

/**
 * Posts a Firebase ID token the way the sign-in page does.
 *
 * @param  array<string, mixed>  $body
 */
function signInWithGoogle(array $body = []): TestResponse
{
    return test()->withHeaders(spaHeaders())->postJson(route('api.auth.google'), ['id_token' => 'firebase-id-token', ...$body]);
}

it('creates a verified community account without a password and asks for a municipality', function () {
    googleReturns('ana@example.com');

    signInWithGoogle()->assertOk()->assertExactJson(['redirect' => '/welcome']);

    $user = User::query()->where('email', 'ana@example.com')->sole();
    expect($user->google_id)->toBe('google-123')
        ->and($user->name)->toBe('Ana Reyes')
        ->and($user->avatar_url)->toBe('https://lh3.googleusercontent.com/a/photo')
        ->and($user->password)->toBeNull()
        ->and($user->hasVerifiedEmail())->toBeTrue()
        ->and($user->hasRole(RoleSlug::Community))->toBeTrue()
        ->and($user->hasCompleteProfile())->toBeFalse();
    $this->assertAuthenticatedAs($user, 'web');
});

it('signs in an account that already has a municipality and keeps a local return path', function () {
    ['municipality' => $municipality] = createTenant();
    $user = User::factory()->community($municipality)->create(['google_id' => 'google-123']);
    googleReturns($user->email);

    signInWithGoogle()->assertExactJson(['redirect' => '/']);
    $this->assertAuthenticatedAs($user, 'web');

    signInWithGoogle(['redirect' => '/app/reports'])->assertExactJson(['redirect' => '/app/reports']);
    signInWithGoogle(['redirect' => '//evil.example/steal'])->assertExactJson(['redirect' => '/']);
});

it('links Google to an existing account with the same verified address', function () {
    $user = User::factory()->create(['email' => 'ana@example.com']);
    googleReturns('ANA@example.com');

    signInWithGoogle()->assertOk();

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

    signInWithGoogle()->assertOk();

    $squatter->refresh();
    expect($squatter->password)->toBeNull()
        ->and($squatter->remember_token)->not->toBe('old-token')
        ->and($squatter->hasVerifiedEmail())->toBeTrue()
        ->and(DB::table('sessions')->where('id', 'squatter')->exists())->toBeFalse();
});

it('refuses an address Google has not verified', function () {
    User::factory()->create(['email' => 'ana@example.com']);
    googleReturns('ana@example.com', verified: false);

    signInWithGoogle()->assertExactJson(['redirect' => '/login?error=google_email_unverified']);

    expect(User::query()->where('email', 'ana@example.com')->sole()->google_id)->toBeNull();
    $this->assertGuest('web');
});

it('refuses suspended accounts', function () {
    $user = User::factory()->suspended()->create(['google_id' => 'google-123']);
    googleReturns($user->email);

    signInWithGoogle()->assertExactJson(['redirect' => '/login?error=account_suspended']);

    $this->assertGuest('web');
});

it('returns to sign-in when the token is not a valid Google sign-in', function () {
    config(['services.firebase.api_key' => 'test-api-key', 'services.firebase.project_id' => 'ecomap-test']);
    $this->mock(FirebaseTokens::class)->shouldReceive('verify')->andThrow(new GoogleSignInRefused('google_failed'));

    signInWithGoogle()->assertExactJson(['redirect' => '/login?error=google_failed']);
    $this->assertGuest('web');
});

it('requires the token', function () {
    googleReturns('ana@example.com');

    $this->withHeaders(spaHeaders())->postJson(route('api.auth.google'), ['intent' => 'sideways'])
        ->assertUnprocessable()
        ->assertJsonValidationErrors(['id_token', 'intent']);
});

it('is unavailable until Firebase is configured', function () {
    config(['services.firebase.api_key' => null, 'services.firebase.project_id' => null]);

    signInWithGoogle()->assertExactJson(['redirect' => '/login?error=google_unavailable']);
    $this->getJson(route('api.settings.public'))->assertOk()
        ->assertJsonPath('data.auth.google', false)
        ->assertJsonPath('data.auth.firebase', null);
});

it('gives the browser the public Firebase configuration', function () {
    config(['services.firebase.api_key' => 'test-api-key', 'services.firebase.project_id' => 'ecomap-test', 'services.firebase.auth_domain' => null]);

    $this->getJson(route('api.settings.public'))->assertOk()
        ->assertJsonPath('data.auth.google', true)
        ->assertJsonPath('data.auth.firebase', [
            'api_key' => 'test-api-key',
            'auth_domain' => 'ecomap-test.firebaseapp.com',
            'project_id' => 'ecomap-test',
        ]);
});
