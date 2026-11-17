<?php

namespace App\Notifications;

use App\Models\Challenge;
use Illuminate\Notifications\Notification;

class ChallengeRewardEarned extends Notification
{
    public function __construct(public readonly Challenge $challenge, public readonly int $points) {}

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
            'kind' => 'challenge.reward',
            'title' => 'Challenge complete · '.$this->challenge->title,
            'body' => $this->points > 0
                ? sprintf('You earned %d EcoPoints for completing this challenge.', $this->points)
                : 'You completed this challenge.',
            'link' => '/app/missions/'.$this->challenge->id,
            'challenge_id' => $this->challenge->id,
        ];
    }
}
