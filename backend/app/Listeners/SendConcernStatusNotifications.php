<?php

namespace App\Listeners;

use App\Enums\ConcernStatus;
use App\Events\ConcernStatusChanged;
use App\Notifications\ConcernStatusUpdated;
use App\Notifications\ConcernSubmittedForReview;
use App\Services\OfficeDirectory;
use Illuminate\Support\Facades\Notification;

class SendConcernStatusNotifications
{
    public function __construct(private readonly OfficeDirectory $offices) {}

    public function handle(ConcernStatusChanged $event): void
    {
        $concern = $event->concern;

        if ($event->to === ConcernStatus::Submitted) {
            $administrators = $this->offices->administrators($concern->municipality_id)
                ->reject(fn ($admin) => $admin->id === $concern->reporter_id);

            Notification::send($administrators, new ConcernSubmittedForReview($concern));

            return;
        }

        if ($event->actor?->id === $concern->reporter_id) {
            return;
        }

        $concern->reporter->notify(new ConcernStatusUpdated($concern, $event->note));
    }
}
