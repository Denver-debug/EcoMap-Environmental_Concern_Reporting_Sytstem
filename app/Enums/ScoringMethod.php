<?php

namespace App\Enums;

enum ScoringMethod: string
{
    case GoalCompletion = 'goal_completion';
    case RankedIndividual = 'ranked_individual';
    case RankedBarangay = 'ranked_barangay';
    case Judged = 'judged';

    public function label(): string
    {
        return match ($this) {
            self::GoalCompletion => 'Reward everyone who reaches the target',
            self::RankedIndividual => 'Reward the top participants when the challenge ends',
            self::RankedBarangay => 'Reward contributors from the leading barangay when the challenge ends',
            self::Judged => 'MENRO picks the winning entries when the contest ends',
        };
    }

    public function isRanked(): bool
    {
        return $this === self::RankedIndividual || $this === self::RankedBarangay;
    }
}
