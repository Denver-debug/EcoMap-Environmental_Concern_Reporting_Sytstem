<?php

namespace App\Enums;

enum EvidencePurpose: string
{
    case Report = 'report';
    case Response = 'response';
    case Resolution = 'resolution';

    public function label(): string
    {
        return match ($this) {
            self::Report => 'Report photo',
            self::Response => 'Response photo',
            self::Resolution => 'Resolution evidence',
        };
    }
}
