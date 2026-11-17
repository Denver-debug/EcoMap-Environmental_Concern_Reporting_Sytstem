<?php

namespace App\Notifications;

use App\Models\User;
use App\Services\SystemSettings;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;
use Illuminate\Support\Str;

/**
 * Sent when an administrator creates an account. The person chooses their
 * own password through the link; nobody else ever knows it.
 */
class AccountInvitation extends Notification
{
    public function __construct(public readonly string $url, public readonly int $minutes, public readonly ?string $invitedBy = null) {}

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
        $days = max(1, intdiv($this->minutes, 1440));
        $who = $this->invitedBy !== null ? "{$this->invitedBy} created" : 'An administrator created';

        return (new MailMessage)
            ->subject("You are invited to {$platform}")
            ->greeting('Hello '.Str::before(trim($notifiable instanceof User ? $notifiable->name : ''), ' ').',')
            ->line("{$who} a {$platform} account for you. Choose a password to start using it.")
            ->action('Choose your password', $this->url)
            ->line("The link works for {$days} ".Str::plural('day', $days).'. If you were not expecting this, ignore this email.');
    }
}
