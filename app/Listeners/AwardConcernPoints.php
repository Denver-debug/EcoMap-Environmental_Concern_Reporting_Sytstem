<?php

namespace App\Listeners;

use App\Enums\ConcernStatus;
use App\Enums\PointEvent;
use App\Events\ConcernStatusChanged;
use App\Services\PointLedger;

/**
 * Credits EcoPoints when a report is verified (and, if configured, when it
 * is resolved). Submission, rejection, and duplicates never earn points.
 */
class AwardConcernPoints
{
    public function __construct(private readonly PointLedger $ledger) {}

    public function handle(ConcernStatusChanged $event): void
    {
        $pointEvent = match ($event->to) {
            ConcernStatus::Verified => PointEvent::ReportVerified,
            ConcernStatus::Resolved => PointEvent::ReportResolved,
            default => null,
        };

        if ($pointEvent !== null) {
            $this->ledger->awardForConcern($event->concern, $pointEvent, $event->occurredAt);
        }
    }
}
