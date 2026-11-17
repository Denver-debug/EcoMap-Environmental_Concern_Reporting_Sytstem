<?php

namespace App\Enums;

enum RoleSlug: string
{
    case SystemAdmin = 'system_admin';
    case DistrictAdmin = 'district_admin';
    case MenroAdmin = 'menro_admin';
    case MenroStaff = 'menro_staff';
    case Community = 'community';

    public function label(): string
    {
        return match ($this) {
            self::SystemAdmin => 'System Administrator',
            self::DistrictAdmin => 'District Administrator',
            self::MenroAdmin => 'MENRO Administrator',
            self::MenroStaff => 'MENRO Staff',
            self::Community => 'Community User',
        };
    }

    /**
     * The jurisdiction an assignment of this role is attached to.
     */
    public function scope(): string
    {
        return match ($this) {
            self::SystemAdmin => 'platform',
            self::DistrictAdmin => 'district',
            self::MenroAdmin, self::MenroStaff => 'office',
            self::Community => 'self',
        };
    }

    public function description(): string
    {
        return match ($this) {
            self::SystemAdmin => 'Platform-wide administration of municipalities, offices, accounts, and shared rules.',
            self::DistrictAdmin => 'Aggregated reporting for municipalities within an assigned district.',
            self::MenroAdmin => 'Manages reports, staff, challenges, and settings for an assigned MENRO office.',
            self::MenroStaff => 'Responds to and resolves reports assigned by the MENRO office.',
            self::Community => 'Submits environmental concerns and participates in challenges.',
        };
    }

    public function isOfficeRole(): bool
    {
        return $this->scope() === 'office';
    }
}
