<?php

use App\Models\User;
use App\Notifications\PasswordResetCode;
use App\Services\PasswordResetCodes;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Notification;
use Illuminate\Testing\TestResponse;

beforeEach(function () {
    Notification::fake();
    $this->withoutDefer();
});

/** The code in the most recent reset email to the user. */
function passwordResetCodeFor(User $user): string
{
    $code = null;

    Notification::assertSentTo($user, PasswordResetCode::class, function (PasswordResetCode $notification) use (&$code) {
        $code = $notification->code;

        return true;
    });

    return $code;
}

function resetPassword(User $user, string $code, array $overrides = []): TestResponse
{
    return test()->postJson(route('api.auth.password.reset'), [
        'email' => $user->email,
        'code' => $code,
        'password' => 'Brand-New!Passw0rd',
        'password_confirmation' => 'Brand-New!Passw0rd',
        ...$overrides,
    ]);
}

it('answers the same for known and unknown addresses but only emails the account a code', function () {
    $user = User::factory()->create(['email' => 'ana@example.com']);

    $known = $this->postJson(route('api.auth.password.email'), ['email' => 'ana@example.com'])->assertOk();
    $unknown = $this->postJson(route('api.auth.password.email'), ['email' => 'nobody@example.com'])->assertOk();

    expect($known->json())->toBe($unknown->json());

    Notification::assertSentTo($user, PasswordResetCode::class, function (PasswordResetCode $notification) use ($user) {
        $mail = $notification->toMail($user);

        return preg_match('/^\d{6}$/', $notification->code) === 1
            && $mail->subject === 'Your EcoMap password reset code'
            && $mail->actionUrl === null
            && str_contains(implode(' ', array_map(strval(...), $mail->introLines)), $notification->code);
    });
    Notification::assertCount(1);
    expect(DB::table('password_reset_tokens')->where('email', 'ana@example.com')->value('token'))
        ->not->toBe(passwordResetCodeFor($user));
});

it('does not email suspended accounts', function () {
    $user = User::factory()->suspended()->create();

    $this->postJson(route('api.auth.password.email'), ['email' => $user->email])->assertOk();

    Notification::assertNothingSent();
});

it('limits requests for one address', function () {
    foreach (range(1, 5) as $attempt) {
        $this->postJson(route('api.auth.password.email'), ['email' => 'ana@example.com'], ['REMOTE_ADDR' => "10.0.0.{$attempt}"])->assertOk();
    }

    $this->postJson(route('api.auth.password.email'), ['email' => 'ana@example.com'], ['REMOTE_ADDR' => '10.0.0.9'])->assertTooManyRequests();
});

it('sends at most one code a minute, and a new code replaces the old one', function () {
    $user = User::factory()->create();
    $codes = app(PasswordResetCodes::class);

    $codes->send($user);
    $first = passwordResetCodeFor($user);
    $codes->send($user);
    Notification::assertSentToTimes($user, PasswordResetCode::class, 1);

    $this->travel(61)->seconds();
    $codes->send($user);
    Notification::assertSentToTimes($user, PasswordResetCode::class, 2);
    $second = passwordResetCodeFor($user);

    if ($first !== $second) {
        expect($codes->check($user, $first))->toBeFalse();
    }
    expect($codes->check($user, $second))->toBeTrue();
});

it('resets the password with the emailed code, confirms the email, and signs out other sessions', function () {
    $user = User::factory()->unverified()->create(['remember_token' => 'old-token']);
    DB::table('sessions')->insert(['id' => 'other-device', 'user_id' => $user->id, 'payload' => '', 'last_activity' => now()->timestamp]);
    config(['session.driver' => 'database']);
    app(PasswordResetCodes::class)->send($user);

    resetPassword($user, passwordResetCodeFor($user), ['email' => strtoupper($user->email)])->assertOk();

    $user->refresh();
    expect(Hash::check('Brand-New!Passw0rd', $user->password))->toBeTrue()
        ->and($user->hasVerifiedEmail())->toBeTrue()
        ->and($user->remember_token)->not->toBe('old-token')
        ->and(DB::table('sessions')->where('user_id', $user->id)->exists())->toBeFalse()
        ->and(DB::table('password_reset_tokens')->where('email', $user->email)->exists())->toBeFalse();
    $this->assertGuest('web');
});

it('accepts each code only once', function () {
    $user = User::factory()->create();
    app(PasswordResetCodes::class)->send($user);
    $code = passwordResetCodeFor($user);

    resetPassword($user, $code)->assertOk();
    resetPassword($user, $code, ['password' => 'Another!Passw0rd-2026', 'password_confirmation' => 'Another!Passw0rd-2026'])
        ->assertUnprocessable()->assertJsonValidationErrors(['code']);

    expect(Hash::check('Brand-New!Passw0rd', $user->fresh()->password))->toBeTrue();
});

it('rejects a wrong code, an unknown address, and an expired code with one generic message', function () {
    $message = 'This code is incorrect or has expired. Check the latest email, or send a new code.';
    $user = User::factory()->create();
    app(PasswordResetCodes::class)->send($user);
    $code = passwordResetCodeFor($user);

    resetPassword($user, $code === '000000' ? '111111' : '000000')
        ->assertUnprocessable()->assertJsonValidationErrors(['code' => $message]);
    resetPassword($user, $code, ['email' => 'nobody@example.com'])
        ->assertUnprocessable()->assertJsonValidationErrors(['code' => $message]);

    $this->travel(61)->minutes();
    resetPassword($user, $code)->assertUnprocessable()->assertJsonValidationErrors(['code' => $message]);

    expect(Hash::check('password', $user->fresh()->password))->toBeTrue();
});

it('stops accepting a code after five guesses', function () {
    $user = User::factory()->create();
    $codes = app(PasswordResetCodes::class);
    $codes->send($user);
    $code = passwordResetCodeFor($user);
    $wrong = $code === '000000' ? '111111' : '000000';

    foreach (range(1, PasswordResetCodes::MAX_ATTEMPTS) as $guess) {
        expect($codes->check($user, $wrong))->toBeFalse();
    }

    expect($codes->check($user, $code))->toBeFalse();
});

it('requires a six-digit code and a confirmed password', function () {
    $user = User::factory()->create();

    resetPassword($user, '12345')->assertUnprocessable()->assertJsonValidationErrors(['code' => 'Enter the 6-digit code from the email.']);
    resetPassword($user, '123456', ['password_confirmation' => 'something-else'])->assertUnprocessable()->assertJsonValidationErrors(['password']);
});
