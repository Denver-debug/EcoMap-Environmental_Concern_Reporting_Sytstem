<?php

use App\Models\Barangay;
use App\Models\MenroOffice;
use App\Models\Municipality;
use App\Services\FirebaseTokens;
use App\Support\GoogleIdentity;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/*
|--------------------------------------------------------------------------
| Test Case
|--------------------------------------------------------------------------
|
| The closure you provide to your test functions is always bound to a specific PHPUnit test
| case class. By default, that class is "PHPUnit\Framework\TestCase". Of course, you may
| need to change it using the "pest()" function to bind different classes or traits.
|
*/

pest()->extend(TestCase::class)
    ->use(RefreshDatabase::class)
    ->in('Feature');

/*
|--------------------------------------------------------------------------
| Expectations
|--------------------------------------------------------------------------
|
| When you're writing tests, you often need to check that values meet certain conditions. The
| "expect()" function gives you access to a set of "expectations" methods that you can use
| to assert different things. Of course, you may extend the Expectation API at any time.
|
*/

expect()->extend('toBeOne', function () {
    return $this->toBe(1);
});

/*
|--------------------------------------------------------------------------
| Functions
|--------------------------------------------------------------------------
*/

/**
 * An onboarded municipality with its MENRO office and one barangay.
 *
 * @return array{municipality: Municipality, office: MenroOffice, barangay: Barangay}
 */
function createTenant(): array
{
    $municipality = Municipality::factory()->create();
    $office = MenroOffice::factory()->create([
        'municipality_id' => $municipality->id,
        'name' => 'MENRO '.$municipality->name,
    ]);
    $barangay = Barangay::factory()->create(['municipality_id' => $municipality->id]);

    return ['municipality' => $municipality, 'office' => $office, 'barangay' => $barangay];
}

/**
 * A password that meets the policy in config/auth.php (length, mixed case,
 * a number, and a symbol).
 */
function strongPassword(): string
{
    return 'Valid!Passw0rd-2026';
}

/**
 * Headers that make Sanctum treat a test request as coming from the SPA,
 * so the session middleware runs.
 *
 * @return array<string, string>
 */
function spaHeaders(): array
{
    return ['Referer' => 'http://localhost:5173/', 'Origin' => 'http://localhost:5173'];
}

/**
 * One ISO base media box: 32-bit size, four-character type, payload.
 */
function isoBox(string $type, string $payload = ''): string
{
    return pack('N', 8 + strlen($payload)).$type.$payload;
}

/**
 * A minimal MP4 that records where it was filmed, as phones do: Android
 * in moov/udta (©xyz), iPhone in moov/meta, plus a track-level udta.
 */
function mp4WithLocation(string $location = '+12.9876+121.4567/'): string
{
    return isoBox('ftyp', 'isom'.pack('N', 512).'isomiso2mp41')
        .isoBox('moov',
            isoBox('mvhd', str_repeat("\1", 100))
            .isoBox('udta', isoBox("\xA9xyz", pack('n', strlen($location)).pack('n', 0x15C7).$location))
            .isoBox('meta', pack('N', 0).isoBox('keys', 'com.apple.quicktime.location.ISO6709').isoBox('ilst', $location))
            .isoBox('trak', isoBox('tkhd', str_repeat("\2", 84)).isoBox('udta', isoBox('name', 'Recorded at '.$location))))
        .isoBox('mdat', str_repeat("\x42", 256));
}

/**
 * Turns Google sign-in on and makes the next POST /auth/google report this
 * Google account, as if Firebase had verified its ID token.
 */
function googleReturns(string $email, bool $verified = true, string $id = 'google-123', ?string $name = 'Ana Reyes'): void
{
    config(['services.firebase.api_key' => 'test-api-key', 'services.firebase.project_id' => 'ecomap-test']);

    test()->mock(FirebaseTokens::class)
        ->shouldReceive('verify')
        ->andReturn(new GoogleIdentity($id, strtolower($email), $verified, $name, 'https://lh3.googleusercontent.com/a/photo'));
}
