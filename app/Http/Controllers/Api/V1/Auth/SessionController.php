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
     * After 3 failed attempts for one address (from any device) within 10
     * minutes, `captcha_token` from Cloudflare Turnstile is required when
     * it is configured; after 5, sign-in is refused until the window passes.
     *
     * A failed sign-in names the wrong field: `email` when no account uses
     * the address, `password` (with the attempts left) when it is incorrect.
     * Once the next attempt needs the human check, the answer also carries a
     * `captcha_token` error so the app can show the check straight away.
     *
     * @unauthenticated
     */
    public function store(LoginRequest $request, ActivityLogger $activity, SignIn $signIn, Turnstile $turnstile, TwoFactor $twoFactor): CurrentUserResource|JsonResponse
    {
        $failuresKey = 'login-failures:'.sha1(RateLimitKey::email($request));
        $failures = RateLimiter::attempts($failuresKey);

        if ($failures >= (int) config('auth.login_failures.lock_after', 5)) {
            $this->refuseLockedOut($request, $failuresKey, $activity);
        }

        if ($failures >= (int) config('auth.login_failures.captcha_after', 3) && Turnstile::configured()
            && ! $turnstile->verify($request->string('captcha_token')->toString() ?: null, $request->ip())) {
            throw ValidationException::withMessages(['captcha_token' => TurnstileToken::MESSAGE]);
        }

        $credentials = $request->safe()->only(['email', 'password']);

        $guard = Auth::guard('web');

        if (! $guard->validate($credentials)) {
            RateLimiter::hit($failuresKey, 60 * (int) config('auth.login_failures.decay_minutes', 10));

            $attempted = $guard->getLastAttempted();

            // Point at the field that is wrong. Registration already tells whether an address is taken,
            // so naming it here reveals nothing new; the per-address captcha and lockout still apply.
            if (! $attempted instanceof User) {
                $messages = ['email' => 'No account uses this email address. Check it for typos, or create an account.'];
            } else {
                // Recorded for existing accounts only, so unknown addresses cannot flood the audit trail.
                $activity->log('user.login_failed', $attempted, [], null, $attempted->municipality_id);

                $messages = ['password' => $attempted->hasPassword()
                    ? $this->wrongPasswordMessage($failuresKey, $failures + 1)
                    : 'This account signs in with Google. Use "Continue with Google", or reset your password to add one.'];
            }

            if ($this->nextAttemptNeedsCaptcha($failures + 1)) {
                $messages['captcha_token'] = TurnstileToken::MESSAGE;
            }

            throw ValidationException::withMessages($messages);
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
     * "Incorrect password." plus how many tries remain before the address is locked out.
     */
    private function wrongPasswordMessage(string $failuresKey, int $failures): string
    {
        $remaining = max(0, (int) config('auth.login_failures.lock_after', 5) - $failures);

        if ($remaining === 0) {
            // The window starts at the first failure, so the pause can be shorter than the full window.
            $window = $this->minutes((int) ceil(max(1, RateLimiter::availableIn($failuresKey)) / 60));

            return "Incorrect password. Sign-in for this account is paused for {$window}. Try again later, or reset your password.";
        }

        $tries = $remaining === 1 ? '1 attempt' : "{$remaining} attempts";
        $window = $this->minutes((int) config('auth.login_failures.decay_minutes', 10));

        return "Incorrect password. {$tries} left before sign-in is paused for {$window}.";
    }

    /**
     * Whether the attempt after this many failures must carry a Turnstile token (rather than being locked out).
     */
    private function nextAttemptNeedsCaptcha(int $failures): bool
    {
        return Turnstile::configured()
            && $failures >= (int) config('auth.login_failures.captcha_after', 3)
            && $failures < (int) config('auth.login_failures.lock_after', 5);
    }

    private function minutes(int $minutes): string
    {
        return "{$minutes} ".($minutes === 1 ? 'minute' : 'minutes');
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

        $minutes = $this->minutes((int) ceil($seconds / 60));

        throw new ThrottleRequestsException(
            "Too many failed sign-ins for this account. Try again in {$minutes}, or reset your password.",
            headers: ['Retry-After' => $seconds],
        );
    }
}
