<?php

namespace App\Notifications;

use App\Models\EcoEvent;

/**
 * Thanks a resident after MENRO checks them in.
 */
class EcoEventAttended extends EcoEventNotification
{
    public function __construct(EcoEvent $event, public readonly int $points)
    {
        parent::__construct($event);
    }

    protected function kind(): string
    {
        return 'event.attended';
    }

    protected function title(): string
    {
        return 'Thanks for joining · '.$this->event->title;
    }

    protected function body(): string
    {
        return $this->points > 0
            ? sprintf('Your attendance was recorded and you earned %d EcoPoints.', $this->points)
            : 'Your attendance was recorded.';
    }
}
