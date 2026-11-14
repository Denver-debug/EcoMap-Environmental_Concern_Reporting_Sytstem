<?php

namespace App\Notifications;

use App\Services\SystemSettings;
use App\Support\FrontendLinks;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;
use Illuminate\Support\Str;
use InvalidArgumentException;

/**
 * Tells the account owner about a change to how their account signs in, so
 * a change they did not make does not go unnoticed. Contains no secrets.
 */
class AccountSecurityNotice extends Notification
{
    /**
     * Subject and explanation per type. {platform} and {detail} are filled in.
     *
     * @var array<string, array{0: string, 1: string}>
     */
    public const TYPES = [
        'password_changed' => ['Your password was changed', 'The password for your {platform} account was changed. Other devices were signed out.'],
        'password_set' => ['A password was added to your account', 'Your {platform} account can now also be opened with your email address and password.'],
        'password_reset' => ['Your password was reset', 'The password for your {platform} account was reset with a code sent to this address. Every device was signed out.'],
        'email_changed' => ['Your email address was changed', 'The email address of your {platform} account was changed to {detail}. This address no longer signs in to it.'],
        'email_changed_by_admin' => ['An administrator changed your email address', 'An administrator changed the email address of your {platform} account to {detail}. This address no longer signs in to it.'],
        'google_linked' => ['Google sign-in was added', 'Your {platform} account can now be opened with the Google account {detail}.'],
        'google_unlinked' => ['Google sign-in was removed', 'Your {platform} account can no longer be opened with Google. Sign in with your email address and password.'],
        'two_factor_enabled' => ['Two-factor authentication is on', 'Signing in to your {platform} account now also needs a code from your authenticator app.'],
        'two_factor_disabled' => ['Two-factor authentication is off', 'Signing in to your {platform} account no longer needs a code from your authenticator app.'],
        'two_factor_reset' => ['An administrator reset your two-factor authentication', 'Your authenticator app no longer works for your {platform} account. Set it up again the next time you sign in.'],
        'recovery_codes_regenerated' => ['New recovery codes were created', 'New two-factor recovery codes were created for your {platform} account. The old ones no longer work.'],
        'recovery_code_used' => ['A recovery code was used to sign in', 'Someone signed in to your {platform} account with a two-factor recovery code. That code no longer works.'],
    ];

    /** Sent to an address that no longer opens the account: resetting the password from it would not help. */
    private const FORMER_ADDRESS = ['email_changed', 'email_changed_by_admin'];

    /**
     * @param  string  $name  the account holder's name, for the greeting
     * @param  string|null  $detail  a new address or Google account, already safe to show
     */
    public function __construct(public readonly string $type, public readonly string $name, public readonly ?string $detail = null)
    {
        if (! isset(self::TYPES[$type])) {
            throw new InvalidArgumentException("Unknown security notice [{$type}].");
        }
    }

    /**
     * @return list<string>
     */
    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        $platform = (string) app(SystemSettings::class)->get('branding.name');
        [$subject, $line] = self::TYPES[$this->type];

        $message = (new MailMessage)
            ->subject("{$subject} ({$platform})")
            ->greeting('Hello '.Str::before(trim($this->name), ' ').',')
            ->line(strtr($line, ['{platform}' => $platform, '{detail}' => (string) $this->detail]))
            ->line('When: '.now()->toDayDateTimeString().' (UTC)');

        if (in_array($this->type, self::FORMER_ADDRESS, true)) {
            return $message->line('If you did not make this change, contact your MENRO office right away.');
        }

        return $message
            ->line('If this was not you, reset your password now and contact your MENRO office.')
            ->action('Reset password', FrontendLinks::url('/forgot-password'));
    }
}
