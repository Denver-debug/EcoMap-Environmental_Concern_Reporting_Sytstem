<?php

use App\Models\ActivityLog;
use App\Models\User;
use App\Notifications\AccountSecurityNotice;
use App\Services\SystemSettings;
use App\Services\TwoFactor;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use PragmaRX\Google2FA\Google2FA;
use Tests\Support\SpaBrowser;

beforeEach(function () {
    Notification::fake();
    $this->withoutDefer();
    ['municipality' => $this->municipality, 'office' => $this->office] = createTenant();
});

/**
 * An account with two-factor on; returns its recovery codes.
 *
 * @return list<string>
 */
function enableTwoFactorFor(User $user): array
{
    $twoFactor = app(TwoFactor::class);
    $twoFactor->begin($user);

    return $twoFactor->confirm($user, currentCodeFor($user->fresh()));
}

/**
 * The code an authenticator app would show right now. With $next, the code
 * for the following 30-second step, which the server also accepts (clock
 * drift) and has not seen yet.
 */
function currentCodeFor(User $user, bool $next = false): string
{
    $engine = app(Google2FA::class);
    $secret = (string) $user->fresh()->two_factor_secret;

    return $next ? $engine->oathTotp($secret, $engine->getTimestamp() + 1) : $engine->getCurrentOtp($secret);
}

function signInAwaitingCode(SpaBrowser $browser, User $user): void
{
    $browser->post(route('api.auth.login'), ['email' => $user->email, 'password' => 'password'])
        ->assertOk()
        ->assertExactJson(['data' => ['two_factor' => true]]);
}

describe('setting up', function () {
    it('shows a QR code and turns on only after a code from the app', function () {
        $user = User::factory()->community($this->municipality)->create();

        $setup = $this->actingAs($user)->postJson(route('api.profile.two-factor.store'))->assertCreated()->json('data');

        expect($setup['secret'])->toHaveLength(32)
            ->and($setup['otpauth_url'])->toStartWith('otpauth://totp/')
            ->and($setup['qr_svg'])->toStartWith('<svg')
            ->and($user->fresh()->hasTwoFactorEnabled())->toBeFalse();

        $this->actingAs($user)->postJson(route('api.profile.two-factor.confirm'), ['code' => '000000'])
            ->assertUnprocessable()->assertJsonValidationErrors('code');

        $codes = $this->actingAs($user)->postJson(route('api.profile.two-factor.confirm'), ['code' => currentCodeFor($user)])
            ->assertOk()->json('data.recovery_codes');

        expect($codes)->toHaveCount(TwoFactor::RECOVERY_CODES)
            ->and($user->fresh()->hasTwoFactorEnabled())->toBeTrue();
        $this->actingAs($user)->getJson(route('api.auth.me'))->assertJsonPath('data.two_factor_enabled', true);
        Notification::assertSentTo($user, AccountSecurityNotice::class, fn (AccountSecurityNotice $notice) => $notice->type === 'two_factor_enabled');
    });

    it('never shows the secret or recovery codes in account data', function () {
        $user = User::factory()->create();
        enableTwoFactorFor($user);

        $json = json_encode($this->actingAs($user)->getJson(route('api.auth.me'))->json());

        expect($json)->not->toContain((string) $user->fresh()->two_factor_secret)
            ->and(array_keys($user->fresh()->toArray()))->not->toContain('two_factor_secret', 'two_factor_recovery_codes');
    });

    it('keeps the secret encrypted at rest', function () {
        $user = User::factory()->create();
        enableTwoFactorFor($user);

        $stored = DB::table('users')->where('id', $user->id)->value('two_factor_secret');

        expect($stored)->not->toBe($user->fresh()->two_factor_secret);
    });
});

describe('signing in', function () {
    it('asks for the code after the password and signs in only once it is right', function () {
        $user = User::factory()->community($this->municipality)->create();
        enableTwoFactorFor($user);
        $browser = new SpaBrowser;

        signInAwaitingCode($browser, $user);
        $browser->get(route('api.auth.me'))->assertUnauthorized();

        $browser->post(route('api.auth.two-factor.challenge'), ['code' => '000000'])->assertUnprocessable()->assertJsonValidationErrors('code');
        $browser->post(route('api.auth.two-factor.challenge'), ['code' => currentCodeFor($user, next: true)])->assertOk()->assertJsonPath('data.id', $user->id);
        $browser->get(route('api.auth.me'))->assertOk();

        expect(ActivityLog::query()->where('action', 'user.logged_in')->sole()->properties)->toBe(['two_factor' => true]);
    });

    it('accepts each code only once', function () {
        $user = User::factory()->create();
        enableTwoFactorFor($user);
        $code = currentCodeFor($user, next: true);

        $first = new SpaBrowser;
        signInAwaitingCode($first, $user);
        $first->post(route('api.auth.two-factor.challenge'), ['code' => $code])->assertOk();

        $second = new SpaBrowser;
        signInAwaitingCode($second, $user);
        $second->post(route('api.auth.two-factor.challenge'), ['code' => $code])->assertUnprocessable();
    });

    it('accepts a recovery code once and tells the owner', function () {
        $user = User::factory()->create();
        $codes = enableTwoFactorFor($user);

        $browser = new SpaBrowser;
        signInAwaitingCode($browser, $user);
        $browser->post(route('api.auth.two-factor.challenge'), ['recovery_code' => strtoupper($codes[0])])->assertOk();

        expect(app(TwoFactor::class)->remainingRecoveryCodes($user->fresh()))->toBe(TwoFactor::RECOVERY_CODES - 1);
        Notification::assertSentTo($user, AccountSecurityNotice::class, fn (AccountSecurityNotice $notice) => $notice->type === 'recovery_code_used');

        $again = new SpaBrowser;
        signInAwaitingCode($again, $user);
        $again->post(route('api.auth.two-factor.challenge'), ['recovery_code' => $codes[0]])->assertUnprocessable()->assertJsonValidationErrors('recovery_code');
    });

    it('starts over after five wrong codes or five minutes', function () {
        $user = User::factory()->create();
        enableTwoFactorFor($user);

        $browser = new SpaBrowser;
        signInAwaitingCode($browser, $user);
        foreach (range(1, 5) as $attempt) {
            $browser->post(route('api.auth.two-factor.challenge'), ['code' => '000000'])->assertUnprocessable();
        }
        $browser->post(route('api.auth.two-factor.challenge'), ['code' => currentCodeFor($user, next: true)])
            ->assertUnprocessable()->assertJsonValidationErrors(['code' => 'Your sign-in took too long or was interrupted. Sign in again.']);

        $slow = new SpaBrowser;
        signInAwaitingCode($slow, $user);
        $this->travel(6)->minutes();
        $slow->post(route('api.auth.two-factor.challenge'), ['code' => currentCodeFor($user, next: true)])->assertUnprocessable();
    });

    it('asks Google sign-ins for the code too', function () {
        $user = User::factory()->create(['google_id' => 'google-1']);
        enableTwoFactorFor($user);
        googleReturns($user->email, id: 'google-1');

        $this->withHeaders(spaHeaders())
            ->postJson(route('api.auth.google'), ['id_token' => 'firebase-id-token', 'redirect' => '/app/reports'])
            ->assertExactJson(['redirect' => '/two-factor-challenge?redirect=%2Fapp%2Freports'])
            ->assertSessionHas('login.two_factor.via', 'google');
        $this->assertGuest('web');
    });

    it('confirms sensitive actions with a code instead of the password', function () {
        $user = User::factory()->create();
        enableTwoFactorFor($user);

        $this->actingAs($user)->withSession([])->postJson(route('api.auth.confirmation.store'), ['code' => currentCodeFor($user, next: true)])
            ->assertOk()->assertJsonPath('data.confirmed', true);
    });
});

describe('staff accounts', function () {
    beforeEach(function () {
        config(['auth.two_factor.enforce_for_staff' => true]);
    });

    it('cannot use staff tools until two-factor is on', function () {
        $staff = User::factory()->menroStaff($this->office)->create();

        $this->actingAs($staff)->getJson(route('api.menro.dashboard'))
            ->assertForbidden()->assertJsonPath('code', 'two_factor_required');
        $this->actingAs($staff)->getJson(route('api.auth.me'))->assertOk()
            ->assertJsonPath('data.two_factor_required', true)
            ->assertJsonPath('data.two_factor_enabled', false);

        enableTwoFactorFor($staff);
        $this->actingAs($staff->fresh())->getJson(route('api.menro.dashboard'))->assertOk();
    });

    it('cannot turn two-factor off while it is required', function () {
        $staff = User::factory()->menroAdmin($this->office)->create();
        enableTwoFactorFor($staff);

        $this->actingAs($staff)->deleteJson(route('api.profile.two-factor.destroy'))->assertUnprocessable();
        expect($staff->fresh()->hasTwoFactorEnabled())->toBeTrue();
    });

    it('is no longer required once a system administrator switches it off', function () {
        $admin = User::factory()->systemAdmin()->create();
        enableTwoFactorFor($admin);
        $staff = User::factory()->menroStaff($this->office)->create();

        $this->actingAs($admin)->putJson(route('api.admin.settings.update'), ['security' => ['staff_two_factor' => false]])
            ->assertOk()->assertJsonPath('data.values.security.staff_two_factor', false);

        $this->actingAs($staff)->getJson(route('api.menro.dashboard'))->assertOk();
        $this->actingAs($staff)->getJson(route('api.auth.me'))->assertJsonPath('data.two_factor_required', false);
        expect(ActivityLog::query()->where('action', 'settings.updated')->where('actor_id', $admin->id)->exists())->toBeTrue();

        $this->actingAs($admin)->putJson(route('api.admin.settings.update'), ['security' => ['staff_two_factor' => true]])->assertOk();

        $this->actingAs($staff)->getJson(route('api.menro.dashboard'))
            ->assertForbidden()->assertJsonPath('code', 'two_factor_required');
    });

    it('asks staff for the code at sign-in only while the requirement is on', function () {
        $staff = User::factory()->menroAdmin($this->office)->create();
        enableTwoFactorFor($staff);

        signInAwaitingCode(new SpaBrowser, $staff);

        config(['auth.two_factor.enforce_for_staff' => false]);
        app(SystemSettings::class)->flush();

        (new SpaBrowser)->post(route('api.auth.login'), ['email' => $staff->email, 'password' => 'password'])
            ->assertOk()->assertJsonPath('data.id', $staff->id);
        expect($staff->fresh()->hasTwoFactorEnabled())->toBeTrue();
    });

    it('still asks residents who turned it on while the staff requirement is off', function () {
        config(['auth.two_factor.enforce_for_staff' => false]);
        $resident = User::factory()->community($this->municipality)->create();
        enableTwoFactorFor($resident);

        signInAwaitingCode(new SpaBrowser, $resident);
    });

    it('only lets system administrators switch the requirement', function () {
        $menroAdmin = User::factory()->menroAdmin($this->office)->create();
        enableTwoFactorFor($menroAdmin);

        $this->actingAs($menroAdmin)->putJson(route('api.admin.settings.update'), ['security' => ['staff_two_factor' => false]])->assertForbidden();
        expect(app(TwoFactor::class)->requiredFor($menroAdmin))->toBeTrue();
    });

    it('leaves residents free to choose', function () {
        $resident = User::factory()->community($this->municipality)->create();
        enableTwoFactorFor($resident);

        $this->actingAs($resident)->getJson(route('api.auth.me'))->assertJsonPath('data.two_factor_required', false);
        $this->actingAs($resident)->deleteJson(route('api.profile.two-factor.destroy'))->assertNoContent();
        expect($resident->fresh()->hasTwoFactorEnabled())->toBeFalse();
    });
});

describe('lost phones', function () {
    it('lets an administrator reset two-factor, which signs the person out everywhere', function () {
        config(['session.driver' => 'database']);
        $admin = User::factory()->systemAdmin()->create();
        $staff = User::factory()->menroStaff($this->office)->create();
        enableTwoFactorFor($staff);
        DB::table('sessions')->insert(['id' => 'staff-phone', 'user_id' => $staff->id, 'payload' => '', 'last_activity' => now()->timestamp]);

        $this->actingAs($admin)->postJson(route('api.admin.users.two-factor.reset', $staff))->assertOk();

        expect($staff->fresh()->hasTwoFactorEnabled())->toBeFalse()
            ->and(DB::table('sessions')->where('id', 'staff-phone')->exists())->toBeFalse();
        Notification::assertSentTo($staff, AccountSecurityNotice::class, fn (AccountSecurityNotice $notice) => $notice->type === 'two_factor_reset');

        $this->actingAs($admin)->postJson(route('api.admin.users.two-factor.reset', $admin))->assertUnprocessable();
    });

    it('has a console command for a locked-out sole administrator', function () {
        $admin = User::factory()->systemAdmin()->create(['email' => 'admin@example.org']);
        enableTwoFactorFor($admin);

        $this->artisan('ecomap:two-factor:reset', ['email' => 'admin@example.org', '--force' => true])->assertSuccessful();

        expect($admin->fresh()->hasTwoFactorEnabled())->toBeFalse();
    });
});
