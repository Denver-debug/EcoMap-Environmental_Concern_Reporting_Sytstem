<?php

use App\Exceptions\GoogleSignInRefused;
use App\Services\FirebaseTokens;
use Firebase\JWT\JWT;
use Illuminate\Support\Facades\Http;

/*
 * Real RS256 tokens signed with a test-only key (tests/Fixtures), served as
 * Google's securetoken key set through a fake HTTP response.
 */

beforeEach(function () {
    config(['services.firebase.api_key' => 'test-api-key', 'services.firebase.project_id' => 'ecomap-test']);

    $details = openssl_pkey_get_details(openssl_pkey_get_private(firebaseTestKey()));
    $base64url = fn (string $bytes) => rtrim(strtr(base64_encode($bytes), '+/', '-_'), '=');

    Http::fake([
        FirebaseTokens::KEYS_URL => Http::response(['keys' => [[
            'kty' => 'RSA',
            'alg' => 'RS256',
            'use' => 'sig',
            'kid' => 'test-key',
            'n' => $base64url($details['rsa']['n']),
            'e' => $base64url($details['rsa']['e']),
        ]]], 200, ['Cache-Control' => 'public, max-age=3600']),
    ]);
});

function firebaseTestKey(): string
{
    return (string) file_get_contents(base_path('tests/Fixtures/firebase-test-private.pem'));
}

/**
 * A Firebase ID token for a Google sign-in, with any claim overridden.
 *
 * @param  array<string, mixed>  $overrides
 */
function firebaseToken(array $overrides = [], string $kid = 'test-key'): string
{
    $now = time();

    return JWT::encode([
        'iss' => 'https://securetoken.google.com/ecomap-test',
        'aud' => 'ecomap-test',
        'auth_time' => $now - 5,
        'iat' => $now - 5,
        'exp' => $now + 3600,
        'sub' => 'firebase-uid-1',
        'email' => 'Ana@Example.com',
        'email_verified' => true,
        'name' => 'Ana Reyes',
        'picture' => 'https://lh3.googleusercontent.com/a/photo',
        'firebase' => [
            'sign_in_provider' => 'google.com',
            'identities' => ['google.com' => ['109876543210'], 'email' => ['ana@example.com']],
        ],
        ...$overrides,
    ], firebaseTestKey(), 'RS256', $kid);
}

it('reads the Google account from a valid token', function () {
    $google = app(FirebaseTokens::class)->verify(firebaseToken());

    expect($google->id)->toBe('109876543210')
        ->and($google->email)->toBe('ana@example.com')
        ->and($google->emailVerified)->toBeTrue()
        ->and($google->name)->toBe('Ana Reyes')
        ->and($google->avatar)->toBe('https://lh3.googleusercontent.com/a/photo');
});

it('caches Google\'s keys', function () {
    $tokens = app(FirebaseTokens::class);
    $tokens->verify(firebaseToken());
    $tokens->verify(firebaseToken());

    Http::assertSentCount(1);
});

it('treats only a literal true as a verified address', function () {
    expect(app(FirebaseTokens::class)->verify(firebaseToken(['email_verified' => 'true']))->emailVerified)->toBeFalse();
});

it('refuses tokens that are not a Google sign-in for this project', function (array $overrides) {
    app(FirebaseTokens::class)->verify(firebaseToken($overrides));
})->with([
    'another project' => [['aud' => 'someone-else']],
    'another issuer' => [['iss' => 'https://securetoken.google.com/someone-else']],
    'expired' => [['exp' => time() - 3600, 'iat' => time() - 7200, 'auth_time' => time() - 7200]],
    'signed in another way' => [['firebase' => ['sign_in_provider' => 'password', 'identities' => ['email' => ['ana@example.com']]]]],
    'no Google account' => [['firebase' => ['sign_in_provider' => 'google.com', 'identities' => []]]],
    'no subject' => [['sub' => '']],
    'signed in the future' => [['auth_time' => time() + 3600]],
])->throws(GoogleSignInRefused::class);

it('refuses tokens signed with another key', function () {
    app(FirebaseTokens::class)->verify(firebaseToken(kid: 'unknown-key'));
})->throws(GoogleSignInRefused::class);

it('refuses tokens whose signature was tampered with', function () {
    [$header, , $signature] = explode('.', firebaseToken());
    $payload = rtrim(strtr(base64_encode((string) json_encode(['sub' => 'attacker', 'aud' => 'ecomap-test'])), '+/', '-_'), '=');

    app(FirebaseTokens::class)->verify("{$header}.{$payload}.{$signature}");
})->throws(GoogleSignInRefused::class);

it('refuses tokens that are not JWTs', function () {
    app(FirebaseTokens::class)->verify('not-a-token');
})->throws(GoogleSignInRefused::class);
