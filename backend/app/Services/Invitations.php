<?php

namespace App\Services;

use App\Models\User;
use App\Notifications\AccountInvitation;
use App\Support\FrontendLinks;

/**
 * Accounts that administrators create start without a password. The
 * person receives a link to choose one; opening it also confirms the
 * address. The link stops working once a password is set.
 */
class Invitations
{
    /**
     * Whether the person has not yet accepted: no password, no Google
     * sign-in, and an unconfirmed address.
     */
    public function pending(User $user): bool
    {
        return $user->password === null && $user->google_id === null && ! $user->hasVerifiedEmail();
    }

    public function send(User $user, ?User $invitedBy = null): void
    {
        $minutes = (int) config('auth.invitation.expire', 4320);
        $hash = sha1($user->email);

        $url = FrontendLinks::signed(
            'api.auth.invitation.accept',
            ['id' => $user->id, 'hash' => $hash],
            $minutes,
            "/accept-invitation/{$user->id}/{$hash}",
        );

        $user->notify(new AccountInvitation($url, $minutes, $invitedBy?->name));
    }
}
