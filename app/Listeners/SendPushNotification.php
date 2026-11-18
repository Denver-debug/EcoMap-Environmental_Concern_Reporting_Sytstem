<?php

namespace App\Listeners;

use App\Models\User;
use App\Services\PushNotifications;
use Illuminate\Notifications\DatabaseNotification;
use Illuminate\Notifications\Events\NotificationSent;

/**
 * Mirrors every in-app (database) notification to the user's devices that
 * turned on push, so no notification class needs its own push channel.
 */
class SendPushNotification
{
    public function __construct(private readonly PushNotifications $push) {}

    public function handle(NotificationSent $event): void
    {
        if ($event->channel !== 'database' || ! $event->notifiable instanceof User || ! $event->response instanceof DatabaseNotification) {
            return;
        }

        $data = $event->response->data;

        if (! isset($data['title'])) {
            return;
        }

        $this->push->queue($event->notifiable, [
            'id' => $event->response->id,
            'kind' => $data['kind'] ?? null,
            'title' => $data['title'],
            'body' => $data['body'] ?? null,
            'link' => $data['link'] ?? null,
        ]);
    }
}
