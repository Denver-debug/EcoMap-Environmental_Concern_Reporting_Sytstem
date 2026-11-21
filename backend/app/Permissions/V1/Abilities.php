<?php

namespace App\Permissions\V1;

use App\Enums\RoleSlug;
use App\Models\User;
use Illuminate\Support\Facades\Gate;

/**
 * Every area-level ability in one place, and the roles that hold it.
 * Record-level rules (one report, one challenge, one account) live in the
 * policies in app/Policies/V1.
 *
 * The SPA authenticates with Sanctum session cookies, so there are no API
 * tokens to carry abilities; they are derived from the user's roles on
 * every request and sent to the SPA through /auth/me.
 */
final class Abilities
{
    public const ManagePlatform = 'manage-platform';

    public const ViewDistrict = 'view-district';

    public const AccessMenro = 'access-menro';

    public const ManageOffice = 'manage-office';

    public const ViewAnalytics = 'view-analytics';

    /**
     * @var array<string, list<RoleSlug>>
     */
    private const ROLES = [
        self::ManagePlatform => [RoleSlug::SystemAdmin],
        self::ViewDistrict => [RoleSlug::SystemAdmin, RoleSlug::DistrictAdmin],
        self::AccessMenro => [RoleSlug::SystemAdmin, RoleSlug::MenroAdmin, RoleSlug::MenroStaff],
        self::ManageOffice => [RoleSlug::SystemAdmin, RoleSlug::MenroAdmin],
        self::ViewAnalytics => [RoleSlug::SystemAdmin, RoleSlug::DistrictAdmin, RoleSlug::MenroAdmin, RoleSlug::MenroStaff],
    ];

    /**
     * Register one gate per ability.
     */
    public static function define(): void
    {
        foreach (array_keys(self::ROLES) as $ability) {
            Gate::define($ability, fn (User $user) => self::holds($user, $ability));
        }
    }

    public static function holds(User $user, string $ability): bool
    {
        return isset(self::ROLES[$ability]) && $user->hasRole(...self::ROLES[$ability]);
    }

    /**
     * The flags /auth/me sends to the SPA, which uses them to show or hide
     * navigation. The server still authorizes every request.
     *
     * @return array<string, bool>
     */
    public static function forUser(User $user): array
    {
        return [
            'manage_platform' => self::holds($user, self::ManagePlatform),
            'view_district' => self::holds($user, self::ViewDistrict),
            'access_menro' => self::holds($user, self::AccessMenro),
            'manage_office' => self::holds($user, self::ManageOffice),
            'manage_challenges' => self::holds($user, self::ManageOffice),
            'manage_events' => self::holds($user, self::ManageOffice),
            'view_analytics' => self::holds($user, self::ViewAnalytics),
            'moderate_gallery' => self::holds($user, self::ManageOffice),
            // Barangay officials post and enter contests for their barangay.
            'represent_barangay' => $user->representedBarangayIds() !== [],
        ];
    }
}
