<?php

namespace App\Listeners;

use App\Enums\ConcernStatus;
use App\Events\ConcernStatusChanged;
use App\Notifications\ConcernStatusUpdated;
use App\Notifications\ConcernSubmittedForReview;
use App\Services\OfficeDirectory;
use App\Services\SystemSettings;
use Illuminate\Support\Facades\Notification;

class SendConcernStatusNotifications
{
    public function __construct(
        private readonly OfficeDirectory $offices,
        private readonly SystemSettings $settings,
    ) {}

    public function handle(ConcernStatusChanged $event): void
    {
        $concern = $event->concern;

        if ($event->to === ConcernStatus::Submitted) {
            if (! $this->settings->enabled('notifications.notify_admins_on_submission')) {
                return;
            }

            $administrators = $this->offices->administrators($concern->municipality_id)
                ->reject(fn ($admin) => $admin->id === $concern->reporter_id);

            Notification::send($administrators, new ConcernSubmittedForReview($concern));

            return;
        }

        if ($event->actor?->id === $concern->reporter_id || ! $this->settings->enabled('notifications.notify_reporter_on_status_change')) {
            return;
        }

        $concern->reporter->notify(new ConcernStatusUpdated($concern, $event->note));
    }
}
