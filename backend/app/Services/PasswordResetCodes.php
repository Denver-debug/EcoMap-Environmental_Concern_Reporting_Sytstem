<?php

namespace App\Services;

use App\Models\User;
use App\Notifications\PasswordResetCode;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * Six-digit codes, sent by email, for choosing a new password. Only a keyed
 * hash of each code is stored, a new code replaces the previous one, and a
 * code stops working once it is used, expires, or has been guessed
 * MAX_ATTEMPTS times. Expiry and the minimum gap between codes come from
 * the password broker settings in config/auth.php.
 */
class PasswordResetCodes
{
    /** Guesses allowed per code, right or wrong. */
    public const MAX_ATTEMPTS = 5;

    /**
     * Email the user a new code, unless one was sent to them moments ago.
     */
    public function send(User $user): void
    {
        $email = $user->getEmailForPasswordReset();
        $sentAt = $this->table()->where('email', $email)->value('created_at');

        if ($sentAt !== null && Carbon::parse($sentAt)->addSeconds($this->setting('throttle'))->isFuture()) {
            return;
        }

        $code = str_pad((string) random_int(0, 999_999), 6, '0', STR_PAD_LEFT);

        $this->table()->updateOrInsert(['email' => $email], [
            'token' => $this->hash($code),
            'attempts' => 0,
            'created_at' => now(),
        ]);

        $user->notify(new PasswordResetCode($code, $this->setting('expire')));
    }

    /**
     * Whether the code is the latest one sent to the user and still usable.
     * Every check counts as a guess.
     */
    public function check(User $user, string $code): bool
    {
        $email = $user->getEmailForPasswordReset();

        // Counted before comparing, in one statement, so parallel guesses cannot exceed the limit.
        $counted = $this->table()
            ->where('email', $email)
            ->where('attempts', '<', self::MAX_ATTEMPTS)
            ->increment('attempts');

        if ($counted === 0) {
            return false;
        }

        $record = $this->table()->where('email', $email)->first();

        return $record !== null
            && Carbon::parse($record->created_at)->addMinutes($this->setting('expire'))->isFuture()
            && hash_equals($record->token, $this->hash($code));
    }

    /**
     * Retire the user's code once it has been used.
     */
    public function forget(User $user): void
    {
        $this->forgetAddress($user->getEmailForPasswordReset());
    }

    /**
     * Retire any code sent to an address, for example one the account no longer uses.
     */
    public function forgetAddress(string $email): void
    {
        $this->table()->where('email', $email)->delete();
    }

    /** Keyed with the application key, so a leaked table alone cannot be searched for codes. */
    private function hash(string $code): string
    {
        return hash_hmac('sha256', $code, (string) config('app.key'));
    }

    private function setting(string $key): int
    {
        return (int) config('auth.passwords.'.config('auth.defaults.passwords').'.'.$key);
    }

    private function table(): Builder
    {
        return DB::table(config('auth.passwords.'.config('auth.defaults.passwords').'.table'));
    }
}
