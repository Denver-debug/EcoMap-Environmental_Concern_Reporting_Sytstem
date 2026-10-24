<?php

namespace App\Enums;

enum LocationSource: string
{
    case Gps = 'gps';
    case Manual = 'manual';

    public function label(): string
    {
        return match ($this) {
            self::Gps => 'Device location',
            self::Manual => 'Placed on map',
        };
    }
}
