<?php

use App\Models\Challenge;
use App\Models\ConcernCategory;
use App\Models\User;
use Illuminate\Auth\Notifications\VerifyEmail;
use Illuminate\Support\Facades\Notification;
use Illuminate\Testing\TestResponse;
use Symfony\Component\Mailer\Exception\TransportException;

beforeEach(function () {
    Notification::fake();
    $this->withoutDefer();
    ['municipality' => $this->municipality, 'barangay' => $this->barangay] = createTenant();
});

/**
 * The link a verification email would contain, split into the API path
 * the frontend posts to and its signed query string.
 *
 * @return array{path: string, query: array<string, string>, url: string}
 */
function verificationLinkFor(User $user): array
{
    $url = null;

    Notification::assertSentTo($user, VerifyEmail::class, function (VerifyEmail $notification) use ($user, &$url) {
        $url = $notification->toMail($user)->actionUrl;

        return true;
    });

    parse_str((string) parse_url($url, PHP_URL_QUERY), $query);
    $segments = explode('/', trim((string) parse_url($url, PHP_URL_PATH), '/'));

    return ['path' => '/api/auth/email/verify/'.$segments[1].'/'.$segments[2], 'query' => $query, 'url' => $url];
}

function postVerification(array $link): TestResponse
{
    return test()->postJson($link['path'].'?'.http_build_query($link['query']));
}

it('emails a frontend verification link when a resident registers', function () {
    $this->withHeaders(spaHeaders())->postJson(route('api.auth.register'), [
        'name' => 'Ana Reyes',
        'email' => 'ana@example.com',
        'password' => 'Secret!Passw0rd-2026',
        'password_confirmation' => 'Secret!Passw0rd-2026',
        'municipality_id' => $this->municipality->id,
    ])->assertCreated()->assertJsonPath('data.email_verified', false);

    $user = User::query()->where('email', 'ana@example.com')->sole();
    $link = verificationLinkFor($user);

    expect($link['url'])->toStartWith(config('ecomap.frontend_url').'/verify-email/'.$user->id.'/')
        ->and($link['query'])->toHaveKeys(['expires', 'signature']);

    Notification::assertSentTo($user, VerifyEmail::class, fn (VerifyEmail $notification) => $notification->toMail($user)->subject === 'Confirm your email for EcoMap');
});

it('reports a mail outage instead of failing with a server error', function () {
    $user = User::factory()->unverified()->community($this->municipality)->create();
    Notification::shouldReceive('send')->andThrow(new TransportException('Daily sending quota exceeded'));

    $this->actingAs($user)->postJson(route('api.auth.verification.send'))
        ->assertServiceUnavailable()
        ->assertJsonPath('message', 'We could not send the email right now. Try again in a few minutes.');
});

it('verifies with the signed link, even when signed out, and only once', function () {
    $user = User::factory()->unverified()->community($this->municipality)->create();
    $user->sendEmailVerificationNotification();
    $link = verificationLinkFor($user);

    postVerification($link)->assertOk()->assertJsonPath('data.email_verified', true);
    expect($user->fresh()->hasVerifiedEmail())->toBeTrue();

    // Opening the link again is harmless.
    postVerification($link)->assertOk();
});

it('rejects a tampered, mismatched, or expired link', function () {
    $user = User::factory()->unverified()->community($this->municipality)->create();
    $user->sendEmailVerificationNotification();
    $link = verificationLinkFor($user);

    postVerification([...$link, 'query' => [...$link['query'], 'signature' => str_repeat('0', 64)]])->assertForbidden();
    postVerification([...$link, 'path' => preg_replace('#/[0-9a-f]{40}$#', '/'.sha1('someone@else.test'), $link['path'])])->assertForbidden();

    $this->travel(2)->days();
    postVerification($link)->assertForbidden();

    expect($user->fresh()->hasVerifiedEmail())->toBeFalse();
});

it('blocks reporting and challenges until the email is verified, but not browsing', function () {
    $user = User::factory()->unverified()->community($this->municipality)->create();
    $challenge = Challenge::factory()->create(['municipality_id' => $this->municipality->id]);

    $this->actingAs($user)->postJson(route('api.reports.store'), [
        'municipality_id' => $this->municipality->id,
        'concern_category_id' => ConcernCategory::factory()->create()->id,
        'description' => 'Garbage dumped beside the national highway.',
        'latitude' => 12.97,
        'longitude' => 121.48,
        'location_source' => 'manual',
        'accuracy_confirmed' => true,
    ])->assertForbidden()->assertJsonPath('message', fn (string $message) => str_contains($message, 'Verify your email'));

    $this->actingAs($user)->postJson(route('api.challenges.enroll', $challenge))->assertForbidden();
    $this->actingAs($user)->deleteJson(route('api.challenges.withdraw', $challenge))->assertForbidden();

    $this->actingAs($user)->getJson(route('api.map.concerns'))->assertOk();
    $this->actingAs($user)->getJson(route('api.reports.index'))->assertOk();
});

it('resends the link, once a minute, and not to verified accounts', function () {
    $user = User::factory()->unverified()->community($this->municipality)->create();

    $this->actingAs($user)->postJson(route('api.auth.verification.send'))->assertAccepted();
    $this->actingAs($user)->postJson(route('api.auth.verification.send'))->assertTooManyRequests();
    Notification::assertSentToTimes($user, VerifyEmail::class, 1);

    $verified = User::factory()->community($this->municipality)->create();
    $this->actingAs($verified)->postJson(route('api.auth.verification.send'))->assertOk()->assertJsonPath('data.email_verified', true);
    Notification::assertNotSentTo($verified, VerifyEmail::class);
});

it('does not change the email address through the profile form', function () {
    $user = User::factory()->community($this->municipality)->create();

    $this->actingAs($user)->patchJson(route('api.profile.update'), [
        'name' => $user->name,
        'email' => 'new-address@example.com',
        'municipality_id' => $this->municipality->id,
    ])->assertUnprocessable()->assertJsonValidationErrors('email');

    // Sending the current address, as older clients do, is still fine.
    $this->actingAs($user)->patchJson(route('api.profile.update'), [
        'name' => 'Ana R. Reyes',
        'email' => $user->email,
        'municipality_id' => $this->municipality->id,
    ])->assertOk()->assertJsonPath('data.email_verified', true);

    expect($user->fresh()->email)->not->toBe('new-address@example.com');
    Notification::assertNothingSent();
});

it('treats accounts created before verification existed as verified', function () {
    $user = User::factory()->unverified()->create();

    (require database_path('migrations/2026_11_02_154134_mark_existing_users_email_verified.php'))->up();

    expect($user->fresh()->hasVerifiedEmail())->toBeTrue();
});
