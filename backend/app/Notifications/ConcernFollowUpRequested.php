<?php

namespace App\Notifications;

/**
 * Tells MENRO the reporter says a resolved concern persists.
 */
class ConcernFollowUpRequested extends ConcernNotification
{
    protected function kind(): string
    {
        return 'concern.follow_up';
    }

    protected function title(): string
    {
        return 'Still a problem · '.$this->concern->reference;
    }

    protected function body(): string
    {
        return 'The reporter says this resolved concern persists. Reopen the report or reply to keep it resolved.';
    }

    protected function link(): string
    {
        return '/menro/concerns/'.$this->concern->id;
    }
}
