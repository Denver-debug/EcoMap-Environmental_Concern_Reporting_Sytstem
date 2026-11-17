<?php

namespace App\Enums;

/**
 * How the reporter set the concern location. "Adjusted" is a device
 * location the reporter then moved, e.g. because they were reporting a
 * problem across the road rather than where they stood.
 */
enum LocationSource: string
{
    case Gps = 'gps';
    case Adjusted = 'adjusted';
    case Manual = 'manual';

    public function label(): string
    {
        return match ($this) {
            self::Gps => 'Device location',
            self::Adjusted => 'Device location, adjusted on map',
            self::Manual => 'Placed on map',
        };
    }
}
