<?php

namespace App\Enums;

/**
 * First-visit walkthroughs, one for each area of the interface.
 */
enum Tour: string
{
    case Community = 'community';
    case Menro = 'menro';
    case Admin = 'admin';
    case District = 'district';
}
