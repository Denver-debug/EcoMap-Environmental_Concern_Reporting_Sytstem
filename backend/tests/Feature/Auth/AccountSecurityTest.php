<?php

use App\Models\ActivityLog;
use App\Models\User;
use Illuminate\Auth\SessionGuard;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Notification;

beforeEach(function () {
    Notification::fake();
    $this->withoutDefer();
});

describe('rate-limited input', function () {
    it('answers 422, not 500, when the email is not a string', function (string $route) {
        $this->postJson(route($route), ['email' => ['ana@example.com'], 'password' => 'x'])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('email');
    })->with(['api.auth.login', 'api.auth.password.email']);

    it('limits sign-in attempts from one device across addresses', function () {
        foreach (range(1, 20) as $attempt) {
            $this->postJson(route('api.auth.login'), ['email' => "user{$attempt}@example.com", 'password' => 'wrong'])->assertUnprocessable();
        }

        $this->postJson(route('api.auth.login'), ['email' => 'another@example.com', 'password' => 'wrong'])->assertTooManyRequests();
    });

    it('does not let code requests use up guesses at a code', function () {
        foreach (range(1, 5) as $attempt) {
            $this->postJson(route('api.auth.password.email'), ['email' => 'ana@example.com'], ['REMOTE_ADDR' => "10.0.1.{$attempt}"])->assertOk();
        }

        $this->postJson(route('api.auth.password.reset'), [
            'email' => 'ana@example.com', 'code' => '123456', 'password' => strongPassword(), 'password_confirmation' => strongPassword(),
        ], ['REMOTE_ADDR' => '10.0.1.9'])->assertUnprocessable()->assertJsonValidationErrors('code');
    });
});

describe('remember me', function () {
    it('lasts 30 days instead of the framework default of 400', function () {
        User::factory()->community()->create(['email' => 'ana@example.com']);
        $guard = auth()->guard('web');
        expect($guard)->toBeInstanceOf(SessionGuard::class);

        $cookie = $this->withHeaders(spaHeaders())
            ->postJson(route('api.auth.login'), ['email' => 'ana@example.com', 'password' => 'password', 'remember' => true])
            ->assertOk()
            ->getCookie($guard->getRecallerName());

        expect($cookie)->not->toBeNull()
            ->and($cookie->getExpiresTime())->toBeGreaterThan(now()->addDays(30)->subMinute()->timestamp)
            ->and($cookie->getExpiresTime())->toBeLessThan(now()->addDays(30)->addMinute()->timestamp);
    });
});

describe('signing out other devices', function () {
    it('rotates the remember token and ends other sessions when the password changes, but keeps this device', function () {
        config(['session.driver' => 'database']);
        $user = User::factory()->community()->create(['email' => 'ana@example.com', 'remember_token' => 'old-token']);
        DB::table('sessions')->insert(['id' => 'other-device', 'user_id' => $user->id, 'payload' => '', 'last_activity' => now()->timestamp]);
        $name = config('session.cookie');

        $session = $this->withHeaders(spaHeaders())
            ->postJson(route('api.auth.login'), ['email' => 'ana@example.com', 'password' => 'password'])
            ->assertOk()
            ->getCookie($name)
            ?->getValue();

        $request = function () use ($name, &$session) {
            $this->app['auth']->forgetGuards();

            return $this->withHeaders(spaHeaders())->withCredentials()->withCookie($name, (string) $session);
        };

        $response = $request()->putJson(route('api.profile.password'), [
            'current_password' => 'password',
            'password' => strongPassword(),
            'password_confirmation' => strongPassword(),
        ])->assertNoContent();
        $session = $response->getCookie($name)?->getValue() ?? $session;

        expect($user->fresh()->remember_token)->not->toBe('old-token')
            ->and(DB::table('sessions')->where('id', 'other-device')->exists())->toBeFalse();
        $request()->getJson(route('api.auth.me'))->assertOk()->assertJsonPath('data.email', 'ana@example.com');
    });

    it('ends every session when an administrator suspends the account', function () {
        config(['session.driver' => 'database']);
        ['municipality' => $municipality] = createTenant();
        $admin = User::factory()->systemAdmin()->create();
        $user = User::factory()->community($municipality)->create(['remember_token' => 'old-token']);
        DB::table('sessions')->insert(['id' => 'their-phone', 'user_id' => $user->id, 'payload' => '', 'last_activity' => now()->timestamp]);

        $this->actingAs($admin)->putJson(route('api.admin.users.update', $user), [
            'name' => $user->name,
            'email' => $user->email,
            'status' => 'suspended',
            'municipality_id' => $municipality->id,
        ])->assertOk();

        expect($user->fresh()->remember_token)->not->toBe('old-token')
            ->and(DB::table('sessions')->where('id', 'their-phone')->exists())->toBeFalse();
    });
});

describe('audit trail', function () {
    it('records failed sign-ins for existing accounts only', function () {
        $user = User::factory()->create(['email' => 'ana@example.com']);

        $this->postJson(route('api.auth.login'), ['email' => 'ana@example.com', 'password' => 'wrong'])->assertUnprocessable();
        $this->postJson(route('api.auth.login'), ['email' => 'nobody@example.com', 'password' => 'wrong'])->assertUnprocessable();

        $failures = ActivityLog::query()->where('action', 'user.login_failed')->get();
        expect($failures)->toHaveCount(1)
            ->and($failures->first()->subject_id)->toBe($user->id)
            ->and($failures->first()->actor_id)->toBeNull();
    });
});

describe('password policy', function () {
    beforeEach(function () {
        ['municipality' => $this->municipality, 'barangay' => $this->barangay] = createTenant();
    });

    function registerWithPassword(string $password)
    {
        return test()->postJson(route('api.auth.register'), [
            'name' => 'Ana Reyes',
            'email' => 'ana@example.com',
            'password' => $password,
            'password_confirmation' => $password,
            'municipality_id' => test()->municipality->id,
            'barangay_id' => test()->barangay->id,
        ]);
    }

    it('refuses passwords that miss a rule, in every environment', function (string $password) {
        expect(app()->environment())->toBe('testing');

        registerWithPassword($password)->assertUnprocessable()->assertJsonValidationErrors('password');
    })->with([
        'too short' => 'Sh0rt!pass',
        'no uppercase' => 'lowercase!passw0rd',
        'no lowercase' => 'UPPERCASE!PASSW0RD',
        'no number' => 'No-Numbers!Here',
        'no symbol' => 'NoSymbols1234abc',
        'too long' => 'Aa1!'.str_repeat('x', 61),
    ]);

    it('accepts a password that meets every rule', function () {
        registerWithPassword(strongPassword())->assertCreated();
    });

    it('refuses a password found in a data breach when the check is on', function () {
        config(['auth.password_policy.breach_check' => true]);
        $hash = strtoupper(sha1(strongPassword()));
        Http::fake(['api.pwnedpasswords.com/*' => Http::response(substr($hash, 5).":42\r\n")]);

        registerWithPassword(strongPassword())->assertUnprocessable()->assertJsonValidationErrors('password');
        Http::assertSent(fn ($request) => $request->url() === 'https://api.pwnedpasswords.com/range/'.substr($hash, 0, 5));
    });

    it('publishes the length limits for sign-up forms', function () {
        $this->getJson(route('api.settings.public'))->assertOk()
            ->assertJsonPath('data.auth.password.min_length', 12)
            ->assertJsonPath('data.auth.password.max_length', 64);
    });
});

describe('Google sign-in', function () {
    it('remembers the device only when the user asked to', function () {
        ['municipality' => $municipality] = createTenant();
        User::factory()->community($municipality)->create(['email' => 'ana@example.com', 'google_id' => 'google-123']);
        googleReturns('ana@example.com');
        $recaller = Auth::guard('web')->getRecallerName();

        $this->withHeaders(spaHeaders())->postJson(route('api.auth.google'), ['id_token' => 'firebase-id-token'])
            ->assertOk()->assertCookieMissing($recaller);

        Auth::guard('web')->logout();

        $this->withHeaders(spaHeaders())->postJson(route('api.auth.google'), ['id_token' => 'firebase-id-token', 'remember' => true])
            ->assertOk()->assertCookie($recaller);
    });
});
