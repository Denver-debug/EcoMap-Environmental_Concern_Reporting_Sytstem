<?php

namespace App\Notifications;

use App\Models\Badge;
use Illuminate\Notifications\Notification;

class BadgeEarned extends Notification
{
    public function __construct(public readonly Badge $badge) {}

    /**
     * @return list<string>
     */
    public function via(object $notifiable): array
    {
        return ['database'];
    }

    /**
     * @return array<string, mixed>
     */
    public function toArray(object $notifiable): array
    {
        return [
            'kind' => 'badge.earned',
            'title' => 'Badge earned · '.$this->badge->name,
            'body' => $this->badge->description,
            'link' => '/app/profile',
            'badge_id' => $this->badge->id,
        ];
    }
}
