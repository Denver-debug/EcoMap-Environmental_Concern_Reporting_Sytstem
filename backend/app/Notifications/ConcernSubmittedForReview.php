<?php

namespace App\Notifications;

/**
 * Tells MENRO administrators a new report is waiting for verification.
 */
class ConcernSubmittedForReview extends ConcernNotification
{
    protected function kind(): string
    {
        return 'concern.submitted';
    }

    protected function title(): string
    {
        return 'New report · '.$this->concern->reference;
    }

    protected function body(): string
    {
        $this->concern->loadMissing(['category:id,name', 'barangay:id,name']);

        return trim(sprintf(
            '%s reported%s and is waiting for verification.',
            $this->concern->category->name,
            $this->concern->barangay ? ' in '.$this->concern->barangay->name : '',
        ));
    }

    protected function link(): string
    {
        return '/menro/concerns/'.$this->concern->id;
    }
}
