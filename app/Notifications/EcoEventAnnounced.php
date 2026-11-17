<?php

namespace App\Notifications;

/**
 * Tells residents of the municipality about a newly published event.
 */
class EcoEventAnnounced extends EcoEventNotification
{
    protected function kind(): string
    {
        return 'event.announced';
    }

    protected function title(): string
    {
        return 'New event · '.$this->event->title;
    }

    protected function body(): string
    {
        $body = $this->event->type->label().', '.$this->whenAndWhere().'.';

        return $this->event->points > 0
            ? sprintf('%s Join and earn %d EcoPoints when MENRO checks you in.', $body, $this->event->points)
            : $body.' Register to get your check-in ticket.';
    }
}
