<?php

namespace App\Notifications;

use App\Services\SystemSettings;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;
use Illuminate\Support\HtmlString;
use Illuminate\Support\Str;

/**
 * The code for choosing a new password. There is no link: the code is typed
 * on the reset page, so the email can be read on any device.
 */
class PasswordResetCode extends Notification
{
    public function __construct(public readonly string $code, public readonly int $minutes) {}

    /**
     * @return list<string>
     */
    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        $name = (string) app(SystemSettings::class)->get('branding.name');

        return (new MailMessage)
            ->subject("Your {$name} password reset code")
            ->greeting('Hello '.Str::before(trim($notifiable->name), ' ').',')
            ->line("We received a request to reset the password for your {$name} account. Enter this code on the reset password page:")
            ->line(new HtmlString('<strong style="display: block; font-size: 30px; letter-spacing: 8px; text-align: center;">'.e($this->code).'</strong>'))
            ->line("The code works for {$this->minutes} minutes. If you did not ask for it, ignore this email; your password stays the same.");
    }
}
