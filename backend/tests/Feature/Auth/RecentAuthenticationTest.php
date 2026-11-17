<?php

use App\Enums\RoleSlug;
use App\Models\ActivityLog;
use App\Models\User;
use App\Services\RecentAuthentication;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

beforeEach(function () {
    config([
        'auth.require_recent_confirmation' => true,
    ]);
});

/**
 * Signs in through the API like the SPA does and returns a function that
 * sends further requests with that session cookie only.
 *
 * @return Closure(): TestCase
 */
function signedInSession(User $user, string $password = 'password'): Closure
{
    $name = config('session.cookie');
    $state = (object) ['cookie' => null];

    $state->cookie = test()->withHeaders(spaHeaders())
        ->postJson(route('api.auth.login'), ['email' => $user->email, 'password' => $password])
        ->assertOk()
        ->getCookie($name)
        ?->getValue();

    return function () use ($name, $state) {
        app('auth')->forgetGuards();

        return test()->withHeaders(spaHeaders())->withCredentials()->withCookie($name, (string) $state->cookie);
    };
}

/**
 * Posts a Firebase ID token for a signed-in user, as the confirmation
 * dialog (intent=confirm) and account settings (intent=link) do.
 */
function googleIntent(string $intent, string $redirect): TestResponse
{
    return test()->withHeaders(spaHeaders())->postJson(route('api.auth.google'), [
        'id_token' => 'firebase-id-token',
        'intent' => $intent,
        'redirect' => $redirect,
    ]);
}

function grantStaffRole(Closure $request, User $target): TestResponse
{
    return $request()->postJson(route('api.admin.users.roles.store', $target), ['role' => 'system_admin']);
}

describe('sensitive actions', function () {
    it('need no prompt right after signing in', function () {
        $admin = User::factory()->systemAdmin()->create();
        $request = signedInSession($admin);

        $request()->getJson(route('api.auth.confirmation.show'))->assertOk()->assertJsonPath('data.confirmed', true);
        grantStaffRole($request, User::factory()->create())->assertOk();
    });

    it('answer 423 once the confirmation lapses, and work again after confirming the password', function () {
        $admin = User::factory()->systemAdmin()->create();
        $target = User::factory()->create();
        $request = signedInSession($admin);

        $this->travel(16)->minutes();

        $request()->getJson(route('api.auth.confirmation.show'))->assertStatus(423);
        grantStaffRole($request, $target)->assertStatus(423)->assertJsonPath('message', 'Confirm it is you to continue.');

        $request()->postJson(route('api.auth.confirmation.store'), ['password' => 'wrong'])
            ->assertUnprocessable()->assertJsonValidationErrors(['password' => 'The password is incorrect.']);
        $request()->postJson(route('api.auth.confirmation.store'), ['password' => 'password'])
            ->assertOk()->assertJsonPath('data.confirmed', true);

        grantStaffRole($request, $target)->assertOk();
        expect(ActivityLog::query()->where('action', 'user.identity_confirmed')->where('subject_id', $admin->id)->exists())->toBeTrue();
    });

    it('still answer 403, not 423, to someone without access', function () {
        $resident = User::factory()->community()->create();
        $request = signedInSession($resident);
        $this->travel(16)->minutes();

        grantStaffRole($request, User::factory()->create())->assertForbidden();
    });

    it('are never confirmed without a browser session', function () {
        $admin = User::factory()->systemAdmin()->create();

        $this->actingAs($admin)->postJson(route('api.admin.users.roles.store', User::factory()->create()), ['role' => 'system_admin'])
            ->assertStatus(423);
    });

    it('cover every account, role, and platform settings change', function (string $method, string $route, array $parameters) {
        $admin = User::factory()->systemAdmin()->create();
        $target = User::factory()->create();
        $assignment = $target->assignRole(RoleSlug::Community);
        $bindings = array_map(fn ($value) => match ($value) {
            'target' => $target,
            'assignment' => $assignment,
            default => $value,
        }, $parameters);

        $this->actingAs($admin)->json($method, route($route, $bindings), [])->assertStatus(423);
    })->with([
        'create account' => ['POST', 'api.admin.users.store', []],
        'edit account' => ['PUT', 'api.admin.users.update', ['user' => 'target']],
        'grant role' => ['POST', 'api.admin.users.roles.store', ['user' => 'target']],
        'revoke role' => ['DELETE', 'api.admin.users.roles.destroy', ['user' => 'target', 'roleAssignment' => 'assignment']],
        'update settings' => ['PUT', 'api.admin.settings.update', []],
        'reset settings' => ['POST', 'api.admin.settings.reset', []],
        'upload branding' => ['POST', 'api.admin.settings.assets.store', ['slot' => 'favicon']],
        'remove branding' => ['DELETE', 'api.admin.settings.assets.destroy', ['slot' => 'favicon']],
    ]);

    it('include setting a first password on a Google-only account', function () {
        $user = User::factory()->create(['password' => null, 'google_id' => 'google-1']);

        $this->actingAs($user)->putJson(route('api.profile.password'), [
            'password' => strongPassword(),
            'password_confirmation' => strongPassword(),
        ])->assertStatus(423);
    });

    it('tell Google-only accounts to confirm with Google', function () {
        $user = User::factory()->create(['password' => null, 'google_id' => 'google-1']);

        $this->actingAs($user)->withSession([])->postJson(route('api.auth.confirmation.store'), ['password' => 'anything'])
            ->assertUnprocessable()->assertJsonValidationErrors(['password' => 'This account signs in with Google. Confirm with Google instead.']);
    });
});

describe('confirming with Google', function () {
    it('confirms the session when the linked Google account signs in', function () {
        $user = User::factory()->create(['password' => null, 'google_id' => 'google-1']);
        googleReturns('ana@gmail.com', id: 'google-1');

        $this->actingAs($user)->withSession([]);

        googleIntent('confirm', '/app/profile')
            ->assertExactJson(['redirect' => '/app/profile?confirmed=1'])
            ->assertSessionHas(RecentAuthentication::SESSION_KEY);
    });

    it('refuses a different Google account and never creates or switches accounts', function () {
        $user = User::factory()->create(['password' => null, 'google_id' => 'google-1']);
        googleReturns('someone@gmail.com', id: 'google-2');

        $this->actingAs($user)->withSession([]);

        googleIntent('confirm', '/app/profile')
            ->assertExactJson(['redirect' => '/app/profile?error=google_mismatch'])
            ->assertSessionMissing(RecentAuthentication::SESSION_KEY);

        expect(User::query()->where('email', 'someone@gmail.com')->exists())->toBeFalse();
        $this->assertAuthenticatedAs($user, 'web');
    });

    it('sends guests to sign in instead', function () {
        googleReturns('ana@gmail.com', id: 'google-1');

        googleIntent('confirm', '/app/profile')->assertExactJson(['redirect' => '/login']);
        $this->assertGuest('web');
    });
});

describe('linking Google', function () {
    it('needs a recent confirmation', function () {
        $user = User::factory()->create();
        googleReturns('ana@gmail.com', id: 'google-1');

        $this->actingAs($user)->withSession([RecentAuthentication::SESSION_KEY => time() - 1000]);

        googleIntent('link', '/menro/account')->assertExactJson(['redirect' => '/menro/account?error=confirm_first']);
        expect($user->fresh()->google_id)->toBeNull();
    });

    it('links a Google account even when its address differs', function () {
        $user = User::factory()->create(['email' => 'ana@lgu.gov.ph']);
        googleReturns('ana@gmail.com', id: 'google-1');

        $this->actingAs($user)->withSession([RecentAuthentication::SESSION_KEY => time()]);

        googleIntent('link', '/menro/account')->assertExactJson(['redirect' => '/menro/account?linked=google']);
        expect($user->fresh()->google_id)->toBe('google-1');
    });

    it('refuses a Google account that opens another account', function () {
        User::factory()->create(['google_id' => 'google-1']);
        $user = User::factory()->create();
        googleReturns('ana@gmail.com', id: 'google-1');

        $this->actingAs($user)->withSession([RecentAuthentication::SESSION_KEY => time()]);

        googleIntent('link', '/app/profile')->assertExactJson(['redirect' => '/app/profile?error=google_in_use']);
        expect($user->fresh()->google_id)->toBeNull();
    });
});
