<?php

namespace App\Http\Controllers\Auth;

use App\Exceptions\GoogleSignInRefused;
use App\Http\Controllers\Controller;
use App\Models\User;
use App\Services\GoogleAccounts;
use App\Services\RecentAuthentication;
use App\Services\SignIn;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Laravel\Socialite\Contracts\User as GoogleUser;
use Laravel\Socialite\Facades\Socialite;
use Laravel\Socialite\Two\AbstractProvider;
use Symfony\Component\HttpFoundation\RedirectResponse as BrowserRedirect;
use Throwable;

/**
 * "Continue with Google". These are browser redirects, not API calls, so
 * they run in the web middleware group with a real session: Google's
 * callback carries no frontend Referer, which the stateful API requires.
 * Every outcome redirects back to the React application.
 *
 * Signed-in users also come here with ?intent=confirm (prove it is them
 * before a sensitive action, for accounts without a password) or
 * ?intent=link (add Google sign-in to their account).
 */
class GoogleController extends Controller
{
    private const INTENDED_KEY = 'oauth.intended';

    /** Whether the user ticked "Keep me signed in" before leaving for Google. */
    private const REMEMBER_KEY = 'oauth.remember';

    /** "confirm" or "link" for a signed-in user; absent when signing in. */
    private const INTENT_KEY = 'oauth.intent';

    private const INTENTS = ['confirm', 'link'];

    /**
     * Leave for Google's consent screen (Socialite's redirect), or come
     * straight back to the frontend when that is not possible.
     */
    public function redirect(Request $request, RecentAuthentication $confirmation): BrowserRedirect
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

        $intent = $request->string('intent')->toString();

        if (in_array($intent, self::INTENTS, true)) {
            if (! Auth::guard('web')->user() instanceof User) {
                return $this->toFrontend('/login');
            }

            // Adding a way to sign in is itself a sensitive action.
            if ($intent === 'link' && ! $confirmation->confirmed($request)) {
                return $this->toFrontend(self::withQuery($this->pullIntended($request) ?? '/', ['error' => 'confirm_first']));
            }

            $request->session()->put(self::INTENT_KEY, $intent);
        } else {
            $request->session()->forget(self::INTENT_KEY);
            $request->session()->put(self::REMEMBER_KEY, $request->boolean('remember'));
        }

        $driver = Socialite::driver('google');

        // Google's driver is an OAuth 2 provider, which takes scopes and extra parameters.
        if ($driver instanceof AbstractProvider) {
            $driver->scopes(['openid', 'email', 'profile'])->with(['prompt' => 'select_account']);
        }

        return $driver->redirect();
    }

    public function callback(Request $request, GoogleAccounts $accounts, RecentAuthentication $confirmation, SignIn $signIn): RedirectResponse
    {
        if (! GoogleAccounts::configured()) {
            return $this->toFrontend('/login?error=google_unavailable');
        }

        $intent = $request->session()->pull(self::INTENT_KEY);
        $intent = in_array($intent, self::INTENTS, true) ? $intent : null;

        // The user closed or declined Google's consent screen.
        if ($request->filled('error')) {
            return $this->failed($request, $intent, 'google_cancelled');
        }

        try {
            $google = Socialite::driver('google')->user();
        } catch (Throwable $exception) {
            report($exception);

            return $this->failed($request, $intent, 'google_failed');
        }

        if ($intent !== null) {
            return $this->completeIntent($request, $intent, $google, $accounts, $confirmation);
        }

        try {
            $user = $accounts->resolve($google);
        } catch (GoogleSignInRefused $refused) {
            return $this->toFrontend('/login?error='.$refused->reason);
        } catch (Throwable $exception) {
            report($exception);

            return $this->toFrontend('/login?error=google_failed');
        }

        if (! $user->isActive()) {
            return $this->toFrontend('/login?error=account_suspended');
        }

        $remember = (bool) $request->session()->pull(self::REMEMBER_KEY, false);

        // Google is the first factor; the authenticator code is still needed.
        if ($user->hasTwoFactorEnabled()) {
            $intended = $this->pullIntended($request);
            $signIn->awaitTwoFactor($request, $user, $remember, 'google');

            return $this->toFrontend('/two-factor-challenge'.($intended ? '?'.http_build_query(['redirect' => $intended]) : ''));
        }

        $signIn->complete($request, $user, $remember, 'google');

        return $this->toFrontend($this->destination($request, $user));
    }

    /**
     * Finish ?intent=confirm or ?intent=link for the signed-in user, then
     * return to the page they came from.
     */
    private function completeIntent(Request $request, string $intent, GoogleUser $google, GoogleAccounts $accounts, RecentAuthentication $confirmation): RedirectResponse
    {
        $user = Auth::guard('web')->user();
        $back = $this->pullIntended($request) ?? '/';

        if (! $user instanceof User) {
            return $this->toFrontend('/login');
        }

        if ($intent === 'confirm') {
            // Only the Google account already linked to this account counts.
            if ($user->google_id === null || ! hash_equals($user->google_id, (string) $google->getId())) {
                return $this->toFrontend(self::withQuery($back, ['error' => 'google_mismatch']));
            }

            $confirmation->confirm($request);

            return $this->toFrontend(self::withQuery($back, ['confirmed' => '1']));
        }

        try {
            $accounts->attach($user, $google);
        } catch (GoogleSignInRefused $refused) {
            return $this->toFrontend(self::withQuery($back, ['error' => $refused->reason]));
        }

        return $this->toFrontend(self::withQuery($back, ['linked' => 'google']));
    }

    private function failed(Request $request, ?string $intent, string $reason): RedirectResponse
    {
        if ($intent === null) {
            return $this->toFrontend('/login?error='.$reason);
        }

        return $this->toFrontend(self::withQuery($this->pullIntended($request) ?? '/', ['error' => $reason]));
    }

    private function destination(Request $request, User $user): string
    {
        $intended = $this->pullIntended($request);

        if (! $user->hasCompleteProfile()) {
            return '/welcome'.($intended ? '?'.http_build_query(['redirect' => $intended]) : '');
        }

        // The frontend's home route sends each user to their own area.
        return $intended ?? '/';
    }

    private function pullIntended(Request $request): ?string
    {
        $intended = $request->session()->pull(self::INTENDED_KEY);

        return is_string($intended) && self::isSafePath($intended) ? $intended : null;
    }

    /**
     * Only paths inside the frontend; never another site.
     */
    private static function isSafePath(string $path): bool
    {
        return str_starts_with($path, '/') && ! str_starts_with($path, '//') && ! str_contains($path, '\\');
    }

    /**
     * @param  array<string, string>  $query
     */
    private static function withQuery(string $path, array $query): string
    {
        return $path.(str_contains($path, '?') ? '&' : '?').http_build_query($query);
    }

    private function toFrontend(string $path): RedirectResponse
    {
        return redirect()->away(rtrim((string) config('ecomap.frontend_url'), '/').$path);
    }
}
