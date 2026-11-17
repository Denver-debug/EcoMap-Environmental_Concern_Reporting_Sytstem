<?php

namespace App\Services;

use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

/**
 * The last step of every sign-in (password, Google, two-factor), and the
 * wait between the first factor and the authenticator code. While a code
 * is awaited the browser holds only the account id in its session: it is
 * not signed in and can do nothing else.
 */
class SignIn
{
    private const PENDING = 'login.two_factor';

    public function __construct(private RecentAuthentication $confirmation, private ActivityLogger $activity) {}

    /**
     * Sign the user in on this device: a fresh session id, sensitive
     * actions unlocked for a while, and an audit entry.
     */
    public function complete(Request $request, User $user, bool $remember, string $via, bool $twoFactor = false): void
    {
        Auth::guard('web')->login($user, $remember);

        if ($request->hasSession()) {
            $request->session()->regenerate();
        }

        // Just signed in: sensitive actions need no extra prompt for a while.
        $this->confirmation->confirm($request);

        $user->forceFill(['last_login_at' => now()])->save();
        $this->activity->log('user.logged_in', $user, array_filter([
            'via' => $via === 'password' ? null : $via,
            'two_factor' => $twoFactor ?: null,
        ]), $user, $user->municipality_id);
    }

    /**
     * The first factor passed; wait for the authenticator code.
     */
    public function awaitTwoFactor(Request $request, User $user, bool $remember, string $via): void
    {
        $request->session()->regenerate();
        $request->session()->put(self::PENDING, [
            'id' => $user->id,
            'remember' => $remember,
            'via' => $via,
            'expires_at' => now()->addMinutes((int) config('auth.two_factor.challenge_minutes', 5))->getTimestamp(),
            'attempts' => 0,
        ]);
    }

    /**
     * The sign-in waiting for a code, or null when there is none or it expired.
     *
     * @return array{user: User, remember: bool, via: string}|null
     */
    public function pending(Request $request): ?array
    {
        if (! $request->hasSession()) {
            return null;
        }

        $pending = $request->session()->get(self::PENDING);

        if (! is_array($pending) || (int) ($pending['expires_at'] ?? 0) < now()->getTimestamp()) {
            $this->forgetPending($request);

            return null;
        }

        $id = $pending['id'] ?? null;
        $user = is_numeric($id) ? User::query()->find((int) $id) : null;

        if ($user === null || ! $user->isActive() || ! $user->hasTwoFactorEnabled()) {
            $this->forgetPending($request);

            return null;
        }

        return ['user' => $user, 'remember' => (bool) ($pending['remember'] ?? false), 'via' => (string) ($pending['via'] ?? 'password')];
    }

    /**
     * Count a wrong code; after too many the sign-in starts over.
     */
    public function failedAttempt(Request $request): void
    {
        $pending = $request->session()->get(self::PENDING);

        if (! is_array($pending)) {
            return;
        }

        $pending['attempts'] = (int) ($pending['attempts'] ?? 0) + 1;

        if ($pending['attempts'] >= (int) config('auth.two_factor.challenge_attempts', 5)) {
            $this->forgetPending($request);

            return;
        }

        $request->session()->put(self::PENDING, $pending);
    }

    public function forgetPending(Request $request): void
    {
        if ($request->hasSession()) {
            $request->session()->forget(self::PENDING);
        }
    }

    /**
     * The id of the account waiting for a code, for rate limiting.
     */
    public static function pendingId(Request $request): ?int
    {
        if (! $request->hasSession()) {
            return null;
        }

        $id = $request->session()->get(self::PENDING.'.id');

        return is_numeric($id) ? (int) $id : null;
    }
}
