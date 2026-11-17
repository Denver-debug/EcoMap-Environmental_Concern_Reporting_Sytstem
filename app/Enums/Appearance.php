<?php

namespace App\Enums;

/**
 * Light or dark interface. System follows the device's preference.
 */
enum Appearance: string
{
    case Light = 'light';
    case Dark = 'dark';
    case System = 'system';
}
