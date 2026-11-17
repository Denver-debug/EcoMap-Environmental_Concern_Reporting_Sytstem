<?php

namespace App\Notifications;

use App\Models\EnvironmentalConcern;
use App\Models\User;
use Carbon\CarbonInterface;

/**
 * Tells MENRO personnel a report was assigned to them.
 */
class ConcernAssigned extends ConcernNotification
{
    public function __construct(
        EnvironmentalConcern $concern,
        public readonly User $assignedBy,
        public readonly ?CarbonInterface $targetDate = null,
    ) {
        parent::__construct($concern);
    }

    protected function kind(): string
    {
        return 'concern.assigned';
    }

    protected function title(): string
    {
        return 'Assigned to you · '.$this->concern->reference;
    }

    protected function body(): string
    {
        $target = $this->targetDate ? ' Target date: '.$this->targetDate->format('j M Y').'.' : '';

        return 'Assigned by '.$this->assignedBy->name.'.'.$target;
    }

    protected function link(): string
    {
        return '/menro/concerns/'.$this->concern->id;
    }
}
