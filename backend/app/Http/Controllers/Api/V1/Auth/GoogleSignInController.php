<?php

namespace App\Http\Controllers\Api\V1\Auth;

use App\Exceptions\GoogleSignInRefused;
use App\Http\Controllers\Api\V1\ApiController;
use App\Http\Requests\Api\V1\Auth\GoogleSignInRequest;
use App\Models\User;
use App\Services\FirebaseTokens;
use App\Services\GoogleAccounts;
use App\Services\RecentAuthentication;
use App\Services\SignIn;
use App\Services\TwoFactor;
use App\Support\GoogleIdentity;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Auth;
use Throwable;

/**
 * @group Authentication
 *
 * "Continue with Google". The browser signs in with Google through Firebase
 * Authentication (a popup), then posts the Firebase ID token here. Every
 * outcome is a path inside the frontend for the browser to open, the same
 * places the sign-in, confirmation, and linking screens already handle.
 *
 * Signed-in users also post here with intent=confirm (prove it is them
 * before a sensitive action, for accounts without a password) or
 * intent=link (add Google sign-in to their account).
 */
class GoogleSignInController extends ApiController
{
    /**
     * Sign in, confirm, or link with a Google account.
     *
     * @unauthenticated
     *
     * @response 200 {"redirect": "/welcome"}
     * @response 200 scenario="Refused" {"redirect": "/login?error=google_email_unverified"}
     */
    public function __invoke(GoogleSignInRequest $request, FirebaseTokens $tokens, GoogleAccounts $accounts, RecentAuthentication $confirmation, SignIn $signIn, TwoFactor $twoFactor): JsonResponse
    {
        $intent = $request->validated('intent');
        $intended = $request->string('redirect')->toString();
        $intended = self::isSafePath($intended) ? $intended : null;

        if (! GoogleAccounts::configured()) {
            return $this->failed($intent, $intended, 'google_unavailable');
        }

        if ($intent !== null) {
            if (! Auth::guard('web')->user() instanceof User) {
                return $this->to('/login');
            }

            // Adding a way to sign in is itself a sensitive action.
            if ($intent === 'link' && ! $confirmation->confirmed($request)) {
                return $this->to(self::withQuery($intended ?? '/', ['error' => 'confirm_first']));
            }
        }

        try {
            $google = $tokens->verify($request->string('id_token')->toString());
        } catch (GoogleSignInRefused $refused) {
            return $this->failed($intent, $intended, $refused->reason);
        }

        if ($intent !== null) {
            return $this->completeIntent($request, $intent, $intended, $google, $accounts, $confirmation);
        }

        try {
            $user = $accounts->resolve($google);
        } catch (GoogleSignInRefused $refused) {
            return $this->to('/login?error='.$refused->reason);
        } catch (Throwable $exception) {
            report($exception);

            return $this->to('/login?error=google_failed');
        }

        if (! $user->isActive()) {
            return $this->to('/login?error=account_suspended');
        }

        $remember = $request->boolean('remember');

        // Google is the first factor; the authenticator code is still needed.
        if ($twoFactor->challengesSignIn($user)) {
            $signIn->awaitTwoFactor($request, $user, $remember, 'google');

            return $this->to('/two-factor-challenge'.($intended ? '?'.http_build_query(['redirect' => $intended]) : ''));
        }

        $signIn->complete($request, $user, $remember, 'google');

        if (! $user->hasCompleteProfile()) {
            return $this->to('/welcome'.($intended ? '?'.http_build_query(['redirect' => $intended]) : ''));
        }

        // The frontend's home route sends each user to their own area.
        return $this->to($intended ?? '/');
    }

    /**
     * Finish intent=confirm or intent=link for the signed-in user, then
     * return to the page they came from.
     */
    private function completeIntent(GoogleSignInRequest $request, string $intent, ?string $intended, GoogleIdentity $google, GoogleAccounts $accounts, RecentAuthentication $confirmation): JsonResponse
    {
        $user = Auth::guard('web')->user();
        $back = $intended ?? '/';

        if (! $user instanceof User) {
            return $this->to('/login');
        }

        if ($intent === 'confirm') {
            // Only the Google account already linked to this account counts.
            if ($user->google_id === null || ! hash_equals($user->google_id, $google->id)) {
                return $this->to(self::withQuery($back, ['error' => 'google_mismatch']));
            }

            $confirmation->confirm($request);

            return $this->to(self::withQuery($back, ['confirmed' => '1']));
        }

        try {
            $accounts->attach($user, $google);
        } catch (GoogleSignInRefused $refused) {
            return $this->to(self::withQuery($back, ['error' => $refused->reason]));
        }

        return $this->to(self::withQuery($back, ['linked' => 'google']));
    }

    private function failed(?string $intent, ?string $intended, string $reason): JsonResponse
    {
        if ($intent === null) {
            return $this->to('/login?error='.$reason);
        }

        return $this->to(self::withQuery($intended ?? '/', ['error' => $reason]));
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

    private function to(string $path): JsonResponse
    {
        return response()->json(['redirect' => $path]);
    }
}
