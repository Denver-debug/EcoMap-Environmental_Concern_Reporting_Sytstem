<?php

namespace App\Enums;

enum ConcernPriority: string
{
    case Normal = 'normal';
    case High = 'high';

    public function label(): string
    {
        return ucfirst($this->value);
    }
}
