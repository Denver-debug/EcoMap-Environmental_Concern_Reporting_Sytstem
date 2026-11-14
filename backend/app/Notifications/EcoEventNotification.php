<?php

namespace App\Notifications;

use App\Models\EcoEvent;
use Illuminate\Notifications\Notification;

/**
 * Shared shape for eco event notifications stored in the database channel.
 * The SPA renders title, body, and link without knowing each type.
 */
abstract class EcoEventNotification extends Notification
{
    public function __construct(public readonly EcoEvent $event) {}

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
     * @return array<string, mixed>
     */
    public function toArray(object $notifiable): array
    {
        return [
            'kind' => $this->kind(),
            'title' => $this->title(),
            'body' => $this->body(),
            'link' => '/app/events/'.$this->event->id,
            'event_id' => $this->event->id,
        ];
    }

    /**
     * "Sat, Nov 15, 7:00 AM at Malamig shoreline", in the municipality's time zone.
     */
    protected function whenAndWhere(): string
    {
        $timezone = $this->event->municipality->timezone ?? config('app.timezone');

        return sprintf('%s at %s', $this->event->starts_at->setTimezone($timezone)->format('D, M j, g:i A'), $this->event->location_name);
    }
}
