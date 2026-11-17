<?php

namespace App\Notifications;

use App\Services\SystemSettings;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;
use Illuminate\Support\Str;

/**
 * Sent to the new address when someone asks to move their account to it.
 * Nothing changes until the link is opened, so an address can never be
 * attached to an account without its owner's say.
 */
class ConfirmNewEmail extends Notification
{
    public function __construct(public readonly string $url, public readonly string $name, public readonly int $minutes) {}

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
        $hours = max(1, intdiv($this->minutes, 60));

        return (new MailMessage)
            ->subject("Confirm your new email for {$platform}")
            ->greeting('Hello '.Str::before(trim($this->name), ' ').',')
            ->line("Someone asked to use this address for their {$platform} account. If that was you, confirm it below; the account then signs in with this address.")
            ->action('Confirm new email address', $this->url)
            ->line("The link works for {$hours} hours. If you did not ask for this, ignore this email; nothing changes.");
    }
}
