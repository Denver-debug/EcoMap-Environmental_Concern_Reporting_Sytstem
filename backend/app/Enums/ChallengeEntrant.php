<?php

namespace App\Enums;

/**
 * Who enters a photo contest: residents, or barangays through their
 * barangay official accounts.
 */
enum ChallengeEntrant: string
{
    case Individual = 'individual';
    case Barangay = 'barangay';

    public function label(): string
    {
        return match ($this) {
            self::Individual => 'Residents enter individually',
            self::Barangay => 'Barangays enter through their barangay accounts',
        };
    }
}
