<?php

namespace App\Services;

use Illuminate\Http\Request;
use Symfony\Component\HttpKernel\Exception\HttpException;

/**
 * Step-up authentication for sensitive actions. Signing in (password,
 * Google, or two-factor) or confirming the password marks the session; the
 * mark lasts auth.password_timeout seconds. Requests without a browser
 * session are never considered confirmed.
 *
 * The same session key as Laravel's password.confirm middleware, so either
 * can read it. This class is used instead of that middleware because it
 * runs after authorization: someone without access gets 403, not a prompt.
 */
class RecentAuthentication
{
    public const SESSION_KEY = 'auth.password_confirmed_at';

    public function enabled(): bool
    {
        return (bool) config('auth.require_recent_confirmation', true);
    }

    public function confirmed(Request $request): bool
    {
        if (! $this->enabled()) {
            return true;
        }

        if (! $request->hasSession()) {
            return false;
        }

        $at = (int) $request->session()->get(self::SESSION_KEY, 0);

        return $at > 0 && now()->getTimestamp() - $at < (int) config('auth.password_timeout', 900);
    }

    /**
     * Seconds until the confirmation lapses (0 when it already has).
     */
    public function remaining(Request $request): int
    {
        if (! $request->hasSession()) {
            return 0;
        }

        $at = (int) $request->session()->get(self::SESSION_KEY, 0);

        return $at > 0 ? max(0, $at + (int) config('auth.password_timeout', 900) - now()->getTimestamp()) : 0;
    }

    public function confirm(Request $request): void
    {
        if ($request->hasSession()) {
            $request->session()->put(self::SESSION_KEY, now()->getTimestamp());
        }
    }

    /**
     * @throws HttpException 423 when the session needs confirming first
     */
    public function ensure(Request $request): void
    {
        if (! $this->confirmed($request)) {
            throw new HttpException(423, 'Confirm it is you to continue.');
        }
    }
}
