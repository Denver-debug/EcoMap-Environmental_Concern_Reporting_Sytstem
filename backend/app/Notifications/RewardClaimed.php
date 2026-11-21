<?php

namespace App\Notifications;

use App\Models\RewardRedemption;
use Illuminate\Notifications\Notification;

/**
 * Confirms to the resident that MENRO handed their reward over.
 */
class RewardClaimed extends Notification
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
            'kind' => 'reward.claimed',
            'title' => 'Reward claimed · '.$this->redemption->reward->title,
            'body' => 'Enjoy your reward, and thank you for caring for your community.',
            'link' => '/app/rewards',
            'redemption_id' => $this->redemption->id,
        ];
    }
}
