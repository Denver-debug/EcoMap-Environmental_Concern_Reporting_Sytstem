<?php

namespace App\Notifications;

/**
 * Tells a reporter MENRO posted a public update on their report.
 */
class ConcernResponsePosted extends ConcernNotification
{
    protected function kind(): string
    {
        return 'concern.response';
    }

    protected function title(): string
    {
        return 'Update on '.$this->concern->reference;
    }

    protected function body(): string
    {
        return 'MENRO posted a new response update on your report.';
    }

    protected function link(): string
    {
        return '/app/reports/'.$this->concern->id;
    }
}
