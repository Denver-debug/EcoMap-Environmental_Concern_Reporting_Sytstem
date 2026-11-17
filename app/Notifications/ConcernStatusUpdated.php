<?php

namespace App\Notifications;

use App\Enums\ConcernStatus;
use App\Models\EnvironmentalConcern;

/**
 * Tells a reporter their report moved to a new status.
 */
class ConcernStatusUpdated extends ConcernNotification
{
    public function __construct(EnvironmentalConcern $concern, public readonly ?string $note = null)
    {
        parent::__construct($concern);
    }

    protected function kind(): string
    {
        return 'concern.status';
    }

    protected function title(): string
    {
        return sprintf('%s · %s', $this->concern->reference, $this->concern->status->label());
    }

    protected function body(): string
    {
        $message = match ($this->concern->status) {
            ConcernStatus::UnderVerification => 'MENRO personnel are reviewing your report.',
            ConcernStatus::Verified => 'Your report was verified. Thank you for helping your community.',
            ConcernStatus::Assigned => 'A MENRO team has been assigned to respond.',
            ConcernStatus::InProgress => 'Response work on your report is in progress.',
            ConcernStatus::Resolved => 'MENRO marked your report as resolved. See the resolution details.',
            ConcernStatus::Rejected => 'Your report could not be verified.',
            ConcernStatus::Duplicate => 'Your report matches an existing report that MENRO is already handling.',
            ConcernStatus::Submitted => 'Your report was received.',
        };

        return filled($this->note) ? $message.' Note: '.$this->note : $message;
    }

    protected function link(): string
    {
        return '/app/reports/'.$this->concern->id;
    }
}
