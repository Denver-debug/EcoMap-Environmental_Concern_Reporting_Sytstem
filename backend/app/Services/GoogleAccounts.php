<?php

namespace App\Services;

use App\Enums\RoleSlug;
use App\Exceptions\GoogleSignInRefused;
use App\Models\User;
use App\Support\GoogleIdentity;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Finds, links, or creates the EcoMap account for a Google sign-in.
 */
class GoogleAccounts
{
    public function __construct(private ActivityLogger $activity, private UserSessions $sessions, private SecurityNotices $notices) {}

    /**
     * Whether Google sign-in (through Firebase) is set up; the button is hidden otherwise.
     */
    public static function configured(): bool
    {
        return FirebaseTokens::configured();
    }

    /**
     * 1. An account already linked to this Google account.
     * 2. An account with the same email address, linked now, but only when
     *    Google has verified that address.
     * 3. Otherwise a new community account. It has no password and is
     *    verified, since Google confirmed the address; the resident chooses
     *    a municipality next.
     *
     * @throws GoogleSignInRefused
     */
    public function resolve(GoogleIdentity $google): User
    {
        $googleId = $google->id;
        $email = $google->email;

        if ($googleId === '' || $email === '') {
            throw new GoogleSignInRefused('google_failed');
        }

        $linked = User::query()->where('google_id', $googleId)->first();

        if ($linked !== null) {
            return $linked;
        }

        if (! $google->emailVerified) {
            throw new GoogleSignInRefused('google_email_unverified');
        }

        $existing = User::query()->where('email', $email)->first();

        return $existing !== null
            ? $this->link($existing, $googleId, $google->avatar)
            : $this->create($google, $googleId, $email);
    }

    /**
     * Add Google sign-in to the signed-in user's account (from Account
     * settings, after a recent confirmation). The Google address need not
     * match: the user proved the account, Google proved the Google account.
     *
     * @throws GoogleSignInRefused when that Google account opens another EcoMap account
     */
    public function attach(User $user, GoogleIdentity $google): void
    {
        $googleId = $google->id;

        if ($googleId === '') {
            throw new GoogleSignInRefused('google_failed');
        }

        $owner = User::query()->where('google_id', $googleId)->first();

        if ($owner !== null && ! $owner->is($user)) {
            throw new GoogleSignInRefused('google_in_use');
        }

        if ($owner !== null) {
            return;
        }

        $user->forceFill([
            'google_id' => $googleId,
            'avatar_url' => $user->avatar_url ?? $google->avatar,
        ])->save();

        $this->activity->log('user.google_linked', $user, ['via' => 'account_settings'], $user, $user->municipality_id);
        $this->notices->send($user, 'google_linked', $google->email ?: null);
    }

    /**
     * Remove Google sign-in. Callers make sure the account keeps a password.
     */
    public function detach(User $user): void
    {
        $user->forceFill(['google_id' => null])->save();

        $this->activity->log('user.google_unlinked', $user, [], $user, $user->municipality_id);
    }

    private function link(User $user, string $googleId, ?string $avatar): User
    {
        $user->forceFill([
            'google_id' => $googleId,
            'avatar_url' => $user->avatar_url ?? $avatar,
        ]);

        // Someone may have registered this address without owning it. Its
        // owner has now proven control through Google, so the unproven
        // password and any sessions created with it stop working.
        if (! $user->hasVerifiedEmail()) {
            $user->forceFill([
                'password' => null,
                'email_verified_at' => now(),
            ]);
            $this->sessions->endAll($user);
        }

        $user->save();
        $this->activity->log('user.google_linked', $user, [], $user, $user->municipality_id);
        $this->notices->send($user, 'google_linked', $user->email);

        return $user;
    }

    private function create(GoogleIdentity $google, string $googleId, string $email): User
    {
        return DB::transaction(function () use ($google, $googleId, $email) {
            $user = new User;
            $user->forceFill([
                'name' => Str::limit(trim((string) ($google->name ?: Str::before($email, '@'))), 120, ''),
                'email' => $email,
                'password' => null,
                'google_id' => $googleId,
                'avatar_url' => $google->avatar,
                'email_verified_at' => now(),
            ])->save();

            $user->assignRole(RoleSlug::Community);
            $this->activity->log('user.registered', $user, ['via' => 'google'], $user);

            return $user;
        });
    }
}
