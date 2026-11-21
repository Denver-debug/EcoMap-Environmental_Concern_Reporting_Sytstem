<?php

namespace App\Enums;

/**
 * Pending → Approved | Rejected, and Approved → Removed. Only approved
 * posts appear in the gallery; residents always see their own.
 */
enum GalleryPostStatus: string
{
    case Pending = 'pending';
    case Approved = 'approved';
    case Rejected = 'rejected';
    case Removed = 'removed';

    public function label(): string
    {
        return match ($this) {
            self::Pending => 'Waiting for review',
            self::Approved => 'In the gallery',
            self::Rejected => 'Not approved',
            self::Removed => 'Removed',
        };
    }
}
