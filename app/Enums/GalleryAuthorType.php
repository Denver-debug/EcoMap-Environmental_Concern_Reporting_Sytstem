<?php

namespace App\Enums;

/**
 * Who a gallery post speaks for. Barangay posts come from a barangay
 * official's account; MENRO posts are published by office personnel
 * without review and never earn EcoPoints.
 */
enum GalleryAuthorType: string
{
    case Resident = 'resident';
    case Barangay = 'barangay';
    case Menro = 'menro';

    public function label(): string
    {
        return match ($this) {
            self::Resident => 'Resident',
            self::Barangay => 'Barangay',
            self::Menro => 'MENRO',
        };
    }
}
