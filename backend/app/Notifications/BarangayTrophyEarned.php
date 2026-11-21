<?php

namespace App\Notifications;

use App\Models\Barangay;
use App\Models\Challenge;
use Illuminate\Notifications\Notification;

/**
 * Tells a barangay's officials their barangay finished on the podium of a
 * barangay challenge or won a barangay photo contest.
 */
class BarangayTrophyEarned extends Notification
{
    public function __construct(public readonly Challenge $challenge, public readonly Barangay $barangay, public readonly int $rank) {}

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
            'kind' => 'barangay.trophy',
            'title' => sprintf('%s placed %s · %s', $this->barangay->name, ContestResult::ordinal($this->rank), $this->challenge->title),
            'body' => $this->rank === 1
                ? 'Your barangay won! The trophy is on your barangay page.'
                : 'Your barangay finished on the podium. The trophy is on your barangay page.',
            'link' => '/app/barangays/'.$this->barangay->id,
            'challenge_id' => $this->challenge->id,
            'barangay_id' => $this->barangay->id,
        ];
    }
}
