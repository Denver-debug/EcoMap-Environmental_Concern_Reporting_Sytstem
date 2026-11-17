<?php

namespace App\Services;

use App\Models\User;
use App\Notifications\AccountSecurityNotice;
use Closure;
use Illuminate\Support\Facades\Notification;
use Throwable;

/**
 * Emails account owners about sign-in changes (see AccountSecurityNotice).
 * Sent after the response, and a mail outage never fails the change that
 * was already saved.
 */
class SecurityNotices
{
    /**
     * @param  key-of<AccountSecurityNotice::TYPES>  $type
     */
    public function send(User $user, string $type, ?string $detail = null): void
    {
        $notice = new AccountSecurityNotice($type, $user->name, $detail);

        defer(fn () => $this->deliver(fn () => $user->notify($notice)));
    }

    /**
     * For an address the account no longer uses (after an email change).
     *
     * @param  key-of<AccountSecurityNotice::TYPES>  $type
     */
    public function sendToAddress(string $email, User $user, string $type, ?string $detail = null): void
    {
        $notice = new AccountSecurityNotice($type, $user->name, $detail);

        defer(fn () => $this->deliver(fn () => Notification::route('mail', $email)->notify($notice)));
    }

    private function deliver(Closure $send): void
    {
        try {
            $send();
        } catch (Throwable $exception) {
            report($exception);
        }
    }
}
