<?php

namespace App\Notifications;

use App\Models\Challenge;
use Illuminate\Notifications\Notification;

/**
 * Photo contest results: to each winner (with their place and EcoPoints)
 * and to the other entrants.
 */
class ContestResult extends Notification
{
    /**
     * @param  int|null  $rank  the entrant's place, or null when they did not win
     */
    public function __construct(public readonly Challenge $challenge, public readonly ?int $rank = null, public readonly int $points = 0) {}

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
            'kind' => $this->rank !== null ? 'contest.won' : 'contest.results',
            'title' => $this->rank !== null
                ? sprintf('You placed %s · %s', self::ordinal($this->rank), $this->challenge->title)
                : 'Winners announced · '.$this->challenge->title,
            'body' => match (true) {
                $this->rank !== null && $this->points > 0 => sprintf('Congratulations! Your photo won and you earned %d EcoPoints.', $this->points),
                $this->rank !== null => 'Congratulations! Your photo is now in the gallery of winners.',
                default => 'Thank you for taking part. See the winning photos.',
            },
            'link' => '/app/missions/'.$this->challenge->id,
            'challenge_id' => $this->challenge->id,
        ];
    }

    public static function ordinal(int $rank): string
    {
        $suffix = in_array($rank % 100, [11, 12, 13], true) ? 'th' : (['th', 'st', 'nd', 'rd'][$rank % 10] ?? 'th');

        return $rank.$suffix;
    }
}
