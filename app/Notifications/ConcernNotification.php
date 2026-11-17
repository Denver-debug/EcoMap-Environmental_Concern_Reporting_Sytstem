<?php

namespace App\Notifications;

use App\Models\EnvironmentalConcern;
use Illuminate\Notifications\Notification;

/**
 * Shared shape for report notifications stored in the database channel.
 * The SPA renders title, body, and link without knowing each type.
 */
abstract class ConcernNotification extends Notification
{
    public function __construct(public readonly EnvironmentalConcern $concern) {}

    /**
     * @return list<string>
     */
    public function via(object $notifiable): array
    {
        return ['database'];
    }

    abstract protected function kind(): string;

    abstract protected function title(): string;

    abstract protected function body(): string;

    /**
     * Frontend route the notification opens.
     */
    abstract protected function link(): string;

    /**
     * @return array<string, mixed>
     */
    public function toArray(object $notifiable): array
    {
        return [
            'kind' => $this->kind(),
            'title' => $this->title(),
            'body' => $this->body(),
            'link' => $this->link(),
            'concern_id' => $this->concern->id,
            'reference' => $this->concern->reference,
            'status' => $this->concern->status->value,
        ];
    }
}
