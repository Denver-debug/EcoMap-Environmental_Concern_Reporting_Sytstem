<?php

namespace App\Enums;

enum ResponseVisibility: string
{
    case Public = 'public';
    case Internal = 'internal';

    public function label(): string
    {
        return match ($this) {
            self::Public => 'Visible to reporter',
            self::Internal => 'MENRO only',
        };
    }
}
