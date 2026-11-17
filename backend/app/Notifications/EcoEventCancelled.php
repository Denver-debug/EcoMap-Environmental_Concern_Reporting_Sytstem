<?php

namespace App\Notifications;

/**
 * Tells registrants MENRO cancelled an event.
 */
class EcoEventCancelled extends EcoEventNotification
{
    protected function kind(): string
    {
        return 'event.cancelled';
    }

    protected function title(): string
    {
        return $this->event->title.' · Cancelled';
    }

    protected function body(): string
    {
        return 'MENRO cancelled this event. Reason: '.$this->event->cancellation_reason;
    }
}
