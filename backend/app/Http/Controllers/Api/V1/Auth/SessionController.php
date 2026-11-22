<?php

namespace App\Http\Controllers\Api\V1\Auth;

use App\Http\Controllers\Api\V1\ApiController;
use App\Http\Requests\Api\V1\Auth\LoginRequest;
use App\Http\Resources\V1\CurrentUserResource;
use App\Models\User;
use App\Rules\TurnstileToken;
use App\Services\ActivityLogger;
use App\Services\SignIn;
use App\Services\Turnstile;
use App\Services\TwoFactor;
use App\Support\RateLimitKey;
use Illuminate\Auth\EloquentUserProvider;
use Illuminate\Http\Exceptions\ThrottleRequestsException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Validation\ValidationException;

/**
 * @group Authentication
 */
class SessionController extends ApiController
{
    /**
     * Sign in with email and password (cookie-based SPA session).
     *
     * When the account uses two-factor authentication, the answer is
     * {"data": {"two_factor": true}} and nobody is signed in yet: send the
     * authenticator code to POST /auth/two-factor-challenge.
     *
     * After 5 failed attempts for one address (from any device) within 15
     * minutes, `captcha_token` from Cloudflare Turnstile is required when
     * it is configured; after 20, sign-in is refused until the window passes.
     *
     * @unauthenticated
     */
    public function store(LoginRequest $request, ActivityLogger $activity, SignIn $signIn, Turnstile $turnstile, TwoFactor $twoFactor): CurrentUserResource|JsonResponse
    {
        $failuresKey = 'login-failures:'.sha1(RateLimitKey::email($request));
        $failures = RateLimiter::attempts($failuresKey);

        if ($failures >= (int) config('auth.login_failures.lock_after', 20)) {
            $this->refuseLockedOut($request, $failuresKey, $activity);
        }

        if ($failures >= (int) config('auth.login_failures.captcha_after', 5) && Turnstile::configured()
            && ! $turnstile->verify($request->string('captcha_token')->toString() ?: null, $request->ip())) {
            throw ValidationException::withMessages(['captcha_token' => TurnstileToken::MESSAGE]);
        }

        $credentials = $request->safe()->only(['email', 'password']);

        $guard = Auth::guard('web');

        if (! $guard->validate($credentials)) {
            RateLimiter::hit($failuresKey, 60 * (int) config('auth.login_failures.decay_minutes', 15));

            // Recorded for existing accounts only, so unknown addresses cannot flood the audit trail.
            $attempted = $guard->getLastAttempted();

            if ($attempted instanceof User) {
                $activity->log('user.login_failed', $attempted, [], null, $attempted->municipality_id);
            }

            throw ValidationException::withMessages([
                'email' => 'These credentials do not match our records.',
            ]);
        }

        /** @var User $user */
        $user = $guard->getLastAttempted();
        RateLimiter::clear($failuresKey);

        if (! $user->isActive()) {
            throw ValidationException::withMessages([
                'email' => 'This account is suspended. Contact your MENRO office.',
            ]);
        }

        $provider = $guard->getProvider();

        if ($provider instanceof EloquentUserProvider) {
            $provider->rehashPasswordIfRequired($user, $credentials);
        }

        if ($twoFactor->challengesSignIn($user)) {
            // The code step is tied to this browser's session; without one there is no way to finish.
            if (! $request->hasSession()) {
                throw ValidationException::withMessages(['email' => 'Sign in from the web app to enter your authenticator code.']);
            }

            $signIn->awaitTwoFactor($request, $user, $request->boolean('remember'), 'password');

            return response()->json(['data' => ['two_factor' => true]]);
        }

        $signIn->complete($request, $user, $request->boolean('remember'), 'password');

        return new CurrentUserResource($user->load(CurrentUserResource::RELATIONS));
    }

    /**
     * Sign out and invalidate the session.
     */
    public function destroy(Request $request): Response
    {
        Auth::guard('web')->logout();

        if ($request->hasSession()) {
            $request->session()->invalidate();
            $request->session()->regenerateToken();
        }

        return response()->noContent();
    }

    /**
     * @throws ThrottleRequestsException
     */
    private function refuseLockedOut(LoginRequest $request, string $failuresKey, ActivityLogger $activity): never
    {
        $seconds = max(1, RateLimiter::availableIn($failuresKey));
        $user = User::query()->where('email', RateLimitKey::email($request))->first();

        if ($user !== null) {
            $activity->log('user.login_locked', $user, [], null, $user->municipality_id);
        }

        $minutes = (int) ceil($seconds / 60);

        throw new ThrottleRequestsException(
            "Too many failed sign-ins for this account. Try again in {$minutes} ".($minutes === 1 ? 'minute' : 'minutes').', or reset your password.',
            headers: ['Retry-After' => $seconds],
        );
    }
}
