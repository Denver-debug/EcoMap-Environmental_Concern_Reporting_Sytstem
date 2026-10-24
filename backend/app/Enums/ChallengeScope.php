<?php

namespace App\Enums;

enum ChallengeScope: string
{
    case Platform = 'platform';
    case Municipality = 'municipality';
    case Barangay = 'barangay';

    public function label(): string
    {
        return match ($this) {
            self::Platform => 'All participating municipalities',
            self::Municipality => 'One municipality',
            self::Barangay => 'Selected barangays',
        };
    }
}
