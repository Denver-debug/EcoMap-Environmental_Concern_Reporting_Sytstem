<?php

namespace App\Http\Controllers\Auth;

use App\Exceptions\GoogleSignInRefused;
use App\Http\Controllers\Controller;
use App\Models\User;
use App\Services\ActivityLogger;
use App\Services\GoogleAccounts;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Laravel\Socialite\Facades\Socialite;
use Throwable;

/**
 * "Continue with Google". These are browser redirects, not API calls, so
 * they run in the web middleware group with a real session: Google's
 * callback carries no frontend Referer, which the stateful API requires.
 * Every outcome redirects back to the React application.
 */
class GoogleController extends Controller
{
    private const INTENDED_KEY = 'oauth.intended';

    public function redirect(Request $request): RedirectResponse
    {
        if (! GoogleAccounts::configured()) {
            return $this->toFrontend('/login?error=google_unavailable');
        }

        $intended = $request->string('redirect')->toString();

        if (self::isSafePath($intended)) {
            $request->session()->put(self::INTENDED_KEY, $intended);
        } else {
            $request->session()->forget(self::INTENDED_KEY);
        }

        return Socialite::driver('google')
            ->scopes(['openid', 'email', 'profile'])
            ->with(['prompt' => 'select_account'])
            ->redirect();
    }

    public function callback(Request $request, GoogleAccounts $accounts, ActivityLogger $activity): RedirectResponse
    {
        if (! GoogleAccounts::configured()) {
            return $this->toFrontend('/login?error=google_unavailable');
        }

        // The user closed or declined Google's consent screen.
        if ($request->filled('error')) {
            return $this->toFrontend('/login?error=google_cancelled');
        }

        try {
            $user = $accounts->resolve(Socialite::driver('google')->user());
        } catch (GoogleSignInRefused $refused) {
            return $this->toFrontend('/login?error='.$refused->reason);
        } catch (Throwable $exception) {
            report($exception);

            return $this->toFrontend('/login?error=google_failed');
        }

        if (! $user->isActive()) {
            return $this->toFrontend('/login?error=account_suspended');
        }

        Auth::guard('web')->login($user, remember: true);
        $request->session()->regenerate();

        $user->forceFill(['last_login_at' => now()])->save();
        $activity->log('user.logged_in', $user, ['via' => 'google'], $user, $user->municipality_id);

        return $this->toFrontend($this->destination($request, $user));
    }

    private function destination(Request $request, User $user): string
    {
        $intended = $request->session()->pull(self::INTENDED_KEY);
        $intended = is_string($intended) && self::isSafePath($intended) ? $intended : null;

        if (! $user->hasCompleteProfile()) {
            return '/welcome'.($intended ? '?'.http_build_query(['redirect' => $intended]) : '');
        }

        // The frontend's home route sends each user to their own area.
        return $intended ?? '/';
    }

    /**
     * Only paths inside the frontend; never another site.
     */
    private static function isSafePath(string $path): bool
    {
        return str_starts_with($path, '/') && ! str_starts_with($path, '//') && ! str_contains($path, '\\');
    }

    private function toFrontend(string $path): RedirectResponse
    {
        return redirect()->away(rtrim((string) config('ecomap.frontend_url'), '/').$path);
    }
}
