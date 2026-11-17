<?php

namespace App\Console\Commands;

use App\Models\User;
use App\Services\ActivityLogger;
use App\Services\TwoFactor;
use App\Services\UserSessions;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;

/**
 * Break-glass reset for someone locked out of two-factor authentication
 * when no administrator can do it from the web (for example the only
 * system administrator lost their phone and recovery codes).
 */
#[Signature('ecomap:two-factor:reset {email : The account\'s email address} {--force : Skip the confirmation prompt}')]
#[Description('Turn off two-factor authentication for an account and sign it out everywhere')]
class ResetTwoFactor extends Command
{
    public function handle(TwoFactor $twoFactor, UserSessions $sessions, ActivityLogger $activity): int
    {
        $user = User::query()->where('email', strtolower(trim((string) $this->argument('email'))))->first();

        if ($user === null) {
            $this->error('No account uses that email address.');

            return self::FAILURE;
        }

        if ($user->two_factor_secret === null) {
            $this->info("Two-factor authentication is not on for {$user->email}.");

            return self::SUCCESS;
        }

        if (! $this->option('force') && ! $this->confirm("Turn off two-factor authentication for {$user->name} <{$user->email}> and sign them out everywhere?")) {
            return self::FAILURE;
        }

        $twoFactor->disable($user);
        $sessions->endAll($user);
        $activity->log('user.two_factor_reset', $user, ['via' => 'console'], null, $user->municipality_id);

        $this->info("Two-factor authentication is off for {$user->email}. They set it up again at their next sign-in.");

        return self::SUCCESS;
    }
}
