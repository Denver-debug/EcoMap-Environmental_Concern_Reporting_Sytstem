<?php

namespace App\Enums;

/**
 * What a gallery post shows: a place someone helped clean, or an entry to
 * a photo contest.
 */
enum GalleryPostKind: string
{
    case CleanUp = 'clean_up';
    case ContestEntry = 'contest_entry';

    public function label(): string
    {
        return match ($this) {
            self::CleanUp => 'Clean-up',
            self::ContestEntry => 'Contest entry',
        };
    }
}
