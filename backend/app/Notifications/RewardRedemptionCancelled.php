<?php

namespace App\Notifications;

use App\Models\RewardRedemption;
use Illuminate\Notifications\Notification;

/**
 * Tells the resident MENRO cancelled their redemption, why, and that the
 * points are back in their balance.
 */
class RewardRedemptionCancelled extends Notification
{
    public function __construct(public readonly RewardRedemption $redemption) {}

    /**
     * @return list<string>
     */
    public function via(object $notifiable): array
    {
        return ['database'];
    }

    /**
     * @return array<string, mixed>
     */
    public function toArray(object $notifiable): array
    {
        return [
            'kind' => 'reward.cancelled',
            'title' => 'Redemption cancelled · '.$this->redemption->reward->title,
            'body' => sprintf('%s Your %d EcoPoints were refunded.', rtrim((string) $this->redemption->cancellation_reason, '.').'.', $this->redemption->points),
            'link' => '/app/rewards',
            'redemption_id' => $this->redemption->id,
        ];
    }
}
