<?php

namespace App\Enums;

/**
 * Draft → Published, and either one → Cancelled. Whether a published
 * event is upcoming, ongoing, or over follows from its schedule.
 */
enum EcoEventStatus: string
{
    case Draft = 'draft';
    case Published = 'published';
    case Cancelled = 'cancelled';

    public function label(): string
    {
        return ucfirst($this->value);
    }
}
