<?php

namespace App\Enums;

enum EcoEventType: string
{
    case CleanUp = 'clean_up';
    case CoastalCleanUp = 'coastal_clean_up';
    case TreePlanting = 'tree_planting';
    case MangrovePlanting = 'mangrove_planting';
    case Seminar = 'seminar';
    case Other = 'other';

    public function label(): string
    {
        return match ($this) {
            self::CleanUp => 'Clean-up drive',
            self::CoastalCleanUp => 'Coastal clean-up',
            self::TreePlanting => 'Tree planting',
            self::MangrovePlanting => 'Mangrove planting',
            self::Seminar => 'Environmental seminar',
            self::Other => 'Community activity',
        };
    }
}
