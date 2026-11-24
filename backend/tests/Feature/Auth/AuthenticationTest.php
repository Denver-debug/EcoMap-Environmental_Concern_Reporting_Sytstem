<?php

use App\Enums\RoleSlug;
use App\Models\Barangay;
use App\Models\Municipality;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;

describe('register', function () {
    it('creates a community account and signs it in', function () {
        ['municipality' => $municipality, 'barangay' => $barangay] = createTenant();

        $response = $this->withHeaders(spaHeaders())->postJson(route('api.auth.register'), [
            'name' => 'Ana Reyes',
            'email' => 'ana@example.com',
            'password' => 'Secret!Passw0rd-2026',
            'password_confirmation' => 'Secret!Passw0rd-2026',
            'municipality_id' => $municipality->id,
            'barangay_id' => $barangay->id,
        ]);

        $response->assertCreated()
            ->assertJsonPath('data.email', 'ana@example.com')
            ->assertJsonPath('data.home', 'community')
            ->assertJsonPath('data.municipality.id', $municipality->id)
            ->assertJsonPath('data.roles.0.slug', RoleSlug::Community->value);

        $user = User::query()->where('email', 'ana@example.com')->firstOrFail();
        expect($user->hasRole(RoleSlug::Community))->toBeTrue()
            ->and($user->hasRole(RoleSlug::MenroAdmin))->toBeFalse();
        $this->assertAuthenticatedAs($user, 'web');
    });

    it('ignores role fields submitted with the registration', function () {
        ['municipality' => $municipality] = createTenant();

        $this->withHeaders(spaHeaders())->postJson(route('api.auth.register'), [
            'name' => 'Mallory',
            'email' => 'mallory@example.com',
            'password' => 'Secret!Passw0rd-2026',
            'password_confirmation' => 'Secret!Passw0rd-2026',
            'municipality_id' => $municipality->id,
            'roles' => ['system_admin'],
            'status' => 'active',
        ])->assertCreated()->assertJsonPath('data.abilities.manage_platform', false);

        expect(User::query()->where('email', 'mallory@example.com')->firstOrFail()->roleSlugs())
            ->toBe([RoleSlug::Community]);
    });

    it('rejects a barangay from another municipality with 422', function () {
        ['municipality' => $municipality] = createTenant();
        $foreignBarangay = Barangay::factory()->create();

        $this->postJson(route('api.auth.register'), [
            'name' => 'Ana Reyes',
            'email' => 'ana@example.com',
            'password' => 'Secret!Passw0rd-2026',
            'password_confirmation' => 'Secret!Passw0rd-2026',
            'municipality_id' => $municipality->id,
            'barangay_id' => $foreignBarangay->id,
        ])->assertUnprocessable()
            ->assertJsonValidationErrors(['barangay_id' => 'Choose a barangay within the selected municipality.']);
    });

    it('rejects a municipality that is not yet onboarded with 422', function () {
        $inactive = Municipality::factory()->inactive()->create();

        $this->postJson(route('api.auth.register'), [
            'name' => 'Ana Reyes',
            'email' => 'ana@example.com',
            'password' => 'Secret!Passw0rd-2026',
            'password_confirmation' => 'Secret!Passw0rd-2026',
            'municipality_id' => $inactive->id,
        ])->assertUnprocessable()->assertJsonValidationErrors(['municipality_id']);
    });

    it('requires the core fields', function () {
        $this->postJson(route('api.auth.register'), [])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['name', 'email', 'password', 'municipality_id']);
    });

    it('rejects a municipality that does not exist with 422', function () {
        $this->postJson(route('api.auth.register'), [
            'name' => 'Ana Reyes',
            'email' => 'ana@example.com',
            'password' => 'Secret!Passw0rd-2026',
            'password_confirmation' => 'Secret!Passw0rd-2026',
            'municipality_id' => 999_999,
        ])->assertUnprocessable()
            ->assertJsonValidationErrors(['municipality_id' => 'Choose a municipality that is currently served by EcoMap.']);
    });

    it('rejects an email that is already registered', function () {
        ['municipality' => $municipality] = createTenant();
        User::factory()->create(['email' => 'ana@example.com']);

        $this->postJson(route('api.auth.register'), [
            'name' => 'Ana Reyes',
            'email' => 'ana@example.com',
            'password' => 'Secret!Passw0rd-2026',
            'password_confirmation' => 'Secret!Passw0rd-2026',
            'municipality_id' => $municipality->id,
        ])->assertUnprocessable()->assertJsonValidationErrors(['email']);

        expect(User::query()->where('email', 'ana@example.com')->count())->toBeOne();
    });

    it('stores the password hashed', function () {
        ['municipality' => $municipality] = createTenant();

        $this->withHeaders(spaHeaders())->postJson(route('api.auth.register'), [
            'name' => 'Ana Reyes',
            'email' => 'ana@example.com',
            'password' => 'Secret!Passw0rd-2026',
            'password_confirmation' => 'Secret!Passw0rd-2026',
            'municipality_id' => $municipality->id,
        ])->assertCreated()->assertJsonMissingPath('data.password');

        $stored = User::query()->where('email', 'ana@example.com')->value('password');
        expect($stored)->not->toBe('Secret!Passw0rd-2026')
            ->and(Hash::check('Secret!Passw0rd-2026', $stored))->toBeTrue();
    });

    it('lets a new account sign in again with its municipality', function () {
        ['municipality' => $municipality] = createTenant();
        $this->withHeaders(spaHeaders())->postJson(route('api.auth.register'), [
            'name' => 'Ana Reyes',
            'email' => 'ana@example.com',
            'password' => 'Secret!Passw0rd-2026',
            'password_confirmation' => 'Secret!Passw0rd-2026',
            'municipality_id' => $municipality->id,
        ])->assertCreated();
        $this->withHeaders(spaHeaders())->postJson(route('api.auth.logout'))->assertNoContent();

        $this->withHeaders(spaHeaders())->postJson(route('api.auth.login'), [
            'email' => 'ana@example.com',
            'password' => 'Secret!Passw0rd-2026',
        ])->assertOk()
            ->assertJsonPath('data.home', 'community')
            ->assertJsonPath('data.municipality.id', $municipality->id);
    });
});

describe('login', function () {
    it('signs in with valid credentials', function () {
        $user = User::factory()->community()->create(['email' => 'ana@example.com']);

        $this->withHeaders(spaHeaders())->postJson(route('api.auth.login'), [
            'email' => 'ana@example.com',
            'password' => 'password',
        ])->assertOk()->assertJsonPath('data.id', $user->id);

        $this->assertAuthenticatedAs($user, 'web');
        expect($user->fresh()?->last_login_at)->not->toBeNull();
    });

    it('rejects an invalid password with 422', function () {
        User::factory()->create(['email' => 'ana@example.com']);

        $this->withHeaders(spaHeaders())->postJson(route('api.auth.login'), [
            'email' => 'ana@example.com',
            'password' => 'wrong-password',
        ])->assertUnprocessable()
            ->assertJsonValidationErrors(['password' => 'Incorrect password. 4 attempts left before sign-in is paused for 10 minutes.'])
            ->assertJsonMissingValidationErrors('email');

        $this->assertGuest('web');
    });

    it('counts down the attempts left with each wrong password', function () {
        User::factory()->create(['email' => 'ana@example.com']);

        foreach (range(1, 3) as $attempt) {
            $this->postJson(route('api.auth.login'), ['email' => 'ana@example.com', 'password' => 'wrong'], ['REMOTE_ADDR' => "10.0.2.{$attempt}"]);
        }

        $this->postJson(route('api.auth.login'), ['email' => 'ana@example.com', 'password' => 'wrong'], ['REMOTE_ADDR' => '10.0.3.1'])
            ->assertJsonValidationErrors(['password' => 'Incorrect password. 1 attempt left before sign-in is paused for 10 minutes.']);

        $this->postJson(route('api.auth.login'), ['email' => 'ana@example.com', 'password' => 'wrong'], ['REMOTE_ADDR' => '10.0.3.2'])
            ->assertJsonValidationErrors(['password' => 'Incorrect password. Sign-in for this account is paused for 10 minutes. Try again later, or reset your password.']);
    });

    it('points a Google-only account to Google sign-in', function () {
        User::factory()->create(['email' => 'ana@example.com', 'password' => null]);

        $this->withHeaders(spaHeaders())->postJson(route('api.auth.login'), [
            'email' => 'ana@example.com',
            'password' => 'anything',
        ])->assertUnprocessable()->assertJsonValidationErrors(['password' => 'This account signs in with Google. Use "Continue with Google", or reset your password to add one.']);
    });

    it('requires an email and password', function () {
        $this->postJson(route('api.auth.login'), [])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['email', 'password']);
    });

    it('tells an unknown email apart from a wrong password', function () {
        $this->withHeaders(spaHeaders())->postJson(route('api.auth.login'), [
            'email' => 'nobody@example.com',
            'password' => 'password',
        ])->assertUnprocessable()
            ->assertJsonValidationErrors(['email' => 'No account uses this email address. Check it for typos, or create an account.'])
            ->assertJsonMissingValidationErrors('password');

        $this->assertGuest('web');
    });

    it('refuses a suspended account with 422', function () {
        User::factory()->suspended()->create(['email' => 'ana@example.com']);

        $this->withHeaders(spaHeaders())->postJson(route('api.auth.login'), [
            'email' => 'ana@example.com',
            'password' => 'password',
        ])->assertUnprocessable()->assertJsonValidationErrors(['email' => 'This account is suspended. Contact your MENRO office.']);

        $this->assertGuest('web');
    });
});

describe('session', function () {
    it('returns 401 for the current user when signed out', function () {
        $this->getJson(route('api.auth.me'))->assertUnauthorized();
    });

    it('signs out the current user', function () {
        $user = User::factory()->create();

        $this->actingAs($user)->withHeaders(spaHeaders())->postJson(route('api.auth.logout'))->assertNoContent();

        $this->assertGuest('web');
    });

    it('keeps the session cookie signed in until sign-out invalidates it', function () {
        User::factory()->community()->create(['email' => 'ana@example.com']);
        $name = config('session.cookie');

        $session = $this->withHeaders(spaHeaders())
            ->postJson(route('api.auth.login'), ['email' => 'ana@example.com', 'password' => 'password'])
            ->assertOk()
            ->getCookie($name)
            ?->getValue();

        // Forget the in-memory user before each request, as a fresh server
        // request would, so only the session cookie carries the sign-in.
        $request = function () use ($name, $session) {
            $this->app['auth']->forgetGuards();

            return $this->withHeaders(spaHeaders())->withCookie($name, (string) $session);
        };

        $request()->getJson(route('api.auth.me'))->assertOk()->assertJsonPath('data.email', 'ana@example.com');
        $request()->postJson(route('api.auth.logout'))->assertNoContent();
        $request()->getJson(route('api.auth.me'))->assertUnauthorized();
    });

    it('rejects guests on protected endpoints with 401', function (string $route) {
        $this->getJson(route($route))->assertUnauthorized();
    })->with(['api.reports.index', 'api.gamification.summary', 'api.admin.users.index', 'api.menro.dashboard', 'api.district.overview']);

    it('returns 403 and signs out a user suspended mid-session', function () {
        $user = User::factory()->suspended()->create();

        $this->actingAs($user)->getJson(route('api.auth.me'))->assertForbidden();

        $this->assertGuest('web');
    });

    it('describes the role context of a MENRO administrator', function () {
        ['municipality' => $municipality, 'office' => $office] = createTenant();
        createTenant();
        $admin = User::factory()->menroAdmin($office)->create();

        $this->actingAs($admin)->getJson(route('api.auth.me'))
            ->assertOk()
            ->assertJsonPath('data.home', 'menro')
            ->assertJsonPath('data.abilities.manage_office', true)
            ->assertJsonPath('data.abilities.manage_platform', false)
            ->assertJsonPath('data.default_municipality_id', null)
            ->assertJsonCount(1, 'data.staff_municipalities')
            ->assertJsonPath('data.staff_municipalities.0.id', $municipality->id);
    });

    it('loads only the municipality and barangay fields the session needs', function () {
        ['municipality' => $municipality, 'barangay' => $barangay] = createTenant();
        $user = User::factory()->community($municipality, $barangay)->create();

        DB::enableQueryLog();
        $this->actingAs($user)->getJson(route('api.auth.me'))
            ->assertOk()
            ->assertJsonPath('data.municipality.id', $municipality->id)
            ->assertJsonPath('data.municipality.timezone', $municipality->timezone)
            ->assertJsonPath('data.barangay.name', $barangay->name);

        expect(collect(DB::getQueryLog())->pluck('query'))->each->not->toMatch('/select\s+\*\s+from\s+["`](municipalities|barangays)["`]/i');
    });
});
