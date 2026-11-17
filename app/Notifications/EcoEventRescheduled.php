<?php

namespace App\Notifications;

/**
 * Tells registrants the time or place of an event changed.
 */
class EcoEventRescheduled extends EcoEventNotification
{
    protected function kind(): string
    {
        return 'event.rescheduled';
    }

    protected function title(): string
    {
        return $this->event->title.' · Schedule changed';
    }

    protected function body(): string
    {
        return 'Now on '.$this->whenAndWhere().'. Your registration still stands.';
    }
}
