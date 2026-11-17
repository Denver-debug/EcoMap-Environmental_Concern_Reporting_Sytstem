<?php

namespace App\Notifications;

use App\Models\EnvironmentalConcern;

/**
 * Tells a reporter MENRO reviewed their follow-up and kept the report resolved.
 */
class ConcernFollowUpAnswered extends ConcernNotification
{
    public function __construct(EnvironmentalConcern $concern, public readonly string $reply)
    {
        parent::__construct($concern);
    }

    protected function kind(): string
    {
        return 'concern.follow_up_answered';
    }

    protected function title(): string
    {
        return $this->concern->reference.' · Follow-up reviewed';
    }

    protected function body(): string
    {
        return 'MENRO reviewed your follow-up and kept the report resolved. Reply: '.$this->reply;
    }

    protected function link(): string
    {
        return '/app/reports/'.$this->concern->id;
    }
}
