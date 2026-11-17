<?php

namespace App\Notifications;

/**
 * Reminds registrants shortly before an event starts.
 */
class EcoEventReminder extends EcoEventNotification
{
    protected function kind(): string
    {
        return 'event.reminder';
    }

    protected function title(): string
    {
        return 'Coming up · '.$this->event->title;
    }

    protected function body(): string
    {
        return $this->whenAndWhere().'. Open your ticket at the event so MENRO staff can scan it.';
    }
}
