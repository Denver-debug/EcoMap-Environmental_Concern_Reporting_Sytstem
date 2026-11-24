<?php

use App\Models\ActivityLog;
use App\Models\User;
use App\Rules\TurnstileToken;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Notification;

beforeEach(function () {
    Notification::fake();
    $this->withoutDefer();
    ['municipality' => $this->municipality, 'barangay' => $this->barangay] = createTenant();
});

function turnstileOn(bool $passes = true): void
{
    config(['services.turnstile.site_key' => 'site-key', 'services.turnstile.secret_key' => 'secret-key']);
    Http::fake(['challenges.cloudflare.com/*' => Http::response(['success' => $passes])]);
}

function failSignIn(string $email, int $times, array $extra = []): void
{
    foreach (range(1, $times) as $attempt) {
        // A different device each time: the count is per address, not per device.
        test()->postJson(route('api.auth.login'), ['email' => $email, 'password' => 'wrong', ...$extra], ['REMOTE_ADDR' => "10.1.0.{$attempt}"])
            ->assertUnprocessable();
    }
}

describe('when configured', function () {
    it('publishes only the site key', function () {
        turnstileOn();

        $this->getJson(route('api.settings.public'))->assertOk()->assertJsonPath('data.auth.captcha', 'site-key');
        expect(json_encode($this->getJson(route('api.settings.public'))->json()))->not->toContain('secret-key');
    });

    it('is required to register and to ask for a reset code', function () {
        turnstileOn();

        $this->postJson(route('api.auth.register'), [
            'name' => 'Ana', 'email' => 'ana@example.com', 'password' => strongPassword(), 'password_confirmation' => strongPassword(),
            'municipality_id' => $this->municipality->id,
        ])->assertUnprocessable()->assertJsonValidationErrors(['captcha_token' => 'Complete the check that you are human.']);

        $this->postJson(route('api.auth.password.email'), ['email' => 'ana@example.com'])
            ->assertUnprocessable()->assertJsonValidationErrors('captcha_token');

        $this->postJson(route('api.auth.register'), [
            'name' => 'Ana', 'email' => 'ana@example.com', 'password' => strongPassword(), 'password_confirmation' => strongPassword(),
            'municipality_id' => $this->municipality->id, 'captcha_token' => 'token-from-widget',
        ])->assertCreated();

        Http::assertSent(fn ($request) => $request['secret'] === 'secret-key' && $request['response'] === 'token-from-widget');
    });

    it('refuses a token Cloudflare rejects, and fails closed when Cloudflare cannot be reached', function () {
        turnstileOn(passes: false);

        $this->postJson(route('api.auth.password.email'), ['email' => 'ana@example.com', 'captcha_token' => 'bad'])
            ->assertUnprocessable()->assertJsonValidationErrors(['captcha_token' => TurnstileToken::MESSAGE]);

        Http::fake(['challenges.cloudflare.com/*' => fn () => throw new ConnectionException('down')]);
        $this->postJson(route('api.auth.password.email'), ['email' => 'ana@example.com', 'captcha_token' => 'token'], ['REMOTE_ADDR' => '10.9.9.9'])
            ->assertUnprocessable()->assertJsonValidationErrors('captcha_token');
    });

    it('is required to sign in after three failures for one address', function () {
        turnstileOn();
        User::factory()->create(['email' => 'ana@example.com']);
        failSignIn('ana@example.com', 2);

        // The third failure already asks for the check, so the app can show it before the next try.
        $this->postJson(route('api.auth.login'), ['email' => 'ana@example.com', 'password' => 'wrong'], ['REMOTE_ADDR' => '10.2.0.9'])
            ->assertUnprocessable()->assertJsonValidationErrors(['password', 'captcha_token' => TurnstileToken::MESSAGE]);

        $this->postJson(route('api.auth.login'), ['email' => 'ana@example.com', 'password' => 'password'], ['REMOTE_ADDR' => '10.2.0.1'])
            ->assertUnprocessable()->assertJsonValidationErrors(['captcha_token' => TurnstileToken::MESSAGE]);

        $this->postJson(route('api.auth.login'), ['email' => 'ana@example.com', 'password' => 'password', 'captcha_token' => 'token'], ['REMOTE_ADDR' => '10.2.0.2'])
            ->assertOk();

        // Success clears the count.
        $this->postJson(route('api.auth.login'), ['email' => 'ana@example.com', 'password' => 'password'], ['REMOTE_ADDR' => '10.2.0.3'])->assertOk();
    });
});

describe('when not configured', function () {
    it('asks for nothing', function () {
        $this->getJson(route('api.settings.public'))->assertJsonPath('data.auth.captcha', null);

        $this->postJson(route('api.auth.register'), [
            'name' => 'Ana', 'email' => 'ana@example.com', 'password' => strongPassword(), 'password_confirmation' => strongPassword(),
            'municipality_id' => $this->municipality->id,
        ])->assertCreated();
        Http::assertNothingSent();
    });
});

describe('repeated failures', function () {
    it('lock one address for 10 minutes after 5 failures, from any device', function () {
        $user = User::factory()->create(['email' => 'ana@example.com']);
        failSignIn('ana@example.com', 5);

        $this->postJson(route('api.auth.login'), ['email' => 'ana@example.com', 'password' => 'password'], ['REMOTE_ADDR' => '10.3.0.1'])
            ->assertTooManyRequests()
            ->assertHeader('Retry-After')
            ->assertJsonPath('message', fn (string $message) => str_starts_with($message, 'Too many failed sign-ins for this account.'));

        expect(ActivityLog::query()->where('action', 'user.login_locked')->where('subject_id', $user->id)->exists())->toBeTrue();

        // Other addresses are unaffected.
        User::factory()->create(['email' => 'joel@example.com']);
        $this->postJson(route('api.auth.login'), ['email' => 'joel@example.com', 'password' => 'password'], ['REMOTE_ADDR' => '10.3.0.2'])->assertOk();

        $this->travel(11)->minutes();
        $this->app['auth']->forgetGuards();
        $this->postJson(route('api.auth.login'), ['email' => 'ana@example.com', 'password' => 'password'], ['REMOTE_ADDR' => '10.3.0.3'])->assertOk();
    });
});
