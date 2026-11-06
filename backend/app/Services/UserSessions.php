<?php

namespace App\Services;

use App\Models\User;
use Illuminate\Support\Facades\DB;

/**
 * Signs an account out everywhere after its credentials change.
 */
class UserSessions
{
    /**
     * Deletes the account's stored sessions. Callers also rotate the
     * remember token, which ends "remember me" sign-ins on other devices.
     */
    public function endAll(User $user): void
    {
        if (config('session.driver') !== 'database') {
            return;
        }

        DB::connection(config('session.connection'))
            ->table((string) config('session.table', 'sessions'))
            ->where('user_id', $user->id)
            ->delete();
    }
}
