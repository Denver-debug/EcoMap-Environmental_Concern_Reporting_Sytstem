<?php

namespace App\Enums;

/**
 * What a reward is. Rewards are never cash: the project gives monetary
 * rewards only when the participating LGU formally authorizes them.
 */
enum RewardKind: string
{
    case EcoGoods = 'eco_goods';
    case Plants = 'plants';
    case Certificate = 'certificate';
    case Experience = 'experience';
    case Other = 'other';

    public function label(): string
    {
        return match ($this) {
            self::EcoGoods => 'Eco goods',
            self::Plants => 'Seedlings and plants',
            self::Certificate => 'Certificate or recognition',
            self::Experience => 'Experience',
            self::Other => 'Other reward',
        };
    }
}
