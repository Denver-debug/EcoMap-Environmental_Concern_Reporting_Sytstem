<?php

namespace App\Support;

use App\Enums\Appearance;
use Illuminate\Validation\Rule;
use InvalidArgumentException;

/**
 * Every setting a system administrator can change, with its default,
 * validation rules, and whether community-facing pages may read it.
 *
 * Deliberately excluded: authorization, rate limits, provider credentials,
 * and anything else that belongs in code or the server environment. The
 * one security switch is whether staff must use two-factor authentication.
 */
final class SettingsRegistry
{
    /**
     * Uploaded branding images, stored under "branding.assets.{slot}".
     *
     * @var list<string>
     */
    public const ASSET_SLOTS = ['primary_logo', 'secondary_logo', 'login_logo', 'sidebar_logo', 'favicon'];

    /**
     * @var list<string>
     */
    public const THEME_COLORS = ['primary', 'secondary', 'accent', 'background', 'surface', 'text', 'muted', 'border', 'success', 'warning', 'danger', 'link'];

    /**
     * The built-in palette each theme colour falls back to (also sent to
     * the settings page, so both sides judge contrast on the same values).
     *
     * @var array<string, string>
     */
    public const THEME_DEFAULTS = [
        'primary' => '#05825a',
        'secondary' => '#063d33',
        'accent' => '#ffc021',
        'background' => '#f3f8f3',
        'surface' => '#ffffff',
        'text' => '#10241c',
        'muted' => '#566b61',
        'border' => '#dfe9e2',
        'success' => '#05825a',
        'warning' => '#e0950b',
        'danger' => '#c42b1c',
        'link' => '#066a4a',
    ];

    /**
     * @var list<string>
     */
    public const MAP_LAYERS = ['street', 'satellite', 'topo'];

    /**
     * Built on each call because defaults follow configuration.
     *
     * @return array<string, array{group: string, default: mixed, rules: array<int, mixed>, public: bool, editable: bool}>
     */
    public static function definitions(): array
    {
        return self::build();
    }

    /**
     * @return array{group: string, default: mixed, rules: array<int, mixed>, public: bool, editable: bool}
     */
    public static function definition(string $key): array
    {
        return self::definitions()[$key] ?? throw new InvalidArgumentException("Unknown setting [{$key}].");
    }

    public static function has(string $key): bool
    {
        return array_key_exists($key, self::definitions());
    }

    /**
     * @return list<string>
     */
    public static function groups(): array
    {
        return array_values(array_unique(array_column(self::definitions(), 'group')));
    }

    /**
     * Keys administrators edit through the settings form (not uploads).
     *
     * @return list<string>
     */
    public static function editableKeys(?string $group = null): array
    {
        return array_keys(array_filter(
            self::definitions(),
            fn (array $definition) => $definition['editable'] && ($group === null || $definition['group'] === $group),
        ));
    }

    /**
     * @return array<string, array{group: string, default: mixed, rules: array<int, mixed>, public: bool, editable: bool}>
     */
    private static function build(): array
    {
        $hexColor = ['nullable', 'string', 'regex:/^#[0-9a-fA-F]{6}$/'];
        $maxPhotos = max(1, (int) config('ecomap.evidence.max_files', 5));
        $maxPhotoMegabytes = max(1, intdiv((int) config('ecomap.evidence.max_kilobytes', 5120), 1024));

        $settings = [
            // Identity shown across the interface and browser tab.
            'branding.name' => ['EcoMap', ['required', 'string', 'min:2', 'max:60']],
            'branding.short_name' => ['EcoMap', ['required', 'string', 'min:2', 'max:20']],
            'branding.tagline' => ['Report. Respond. Restore.', ['nullable', 'string', 'max:120']],
            'branding.description' => ['Report, track, and respond to environmental concerns with your MENRO office.', ['nullable', 'string', 'max:200']],
            'branding.browser_title' => [null, ['nullable', 'string', 'max:80']],
            'branding.organization' => [null, ['nullable', 'string', 'max:120']],
            'branding.footer_text' => [null, ['nullable', 'string', 'max:240']],
            'branding.contact_email' => [null, ['nullable', 'string', 'email', 'max:120']],
            'branding.contact_phone' => [null, ['nullable', 'string', 'regex:/^[0-9+\-\s()]{7,40}$/']],
            'branding.welcome_message' => [null, ['nullable', 'string', 'max:500']],

            'appearance.default_mode' => [Appearance::System->value, ['required', Rule::enum(Appearance::class)]],

            'map.default_center_lat' => [12.88, ['required', 'numeric', 'between:-90,90']],
            'map.default_center_lng' => [121.77, ['required', 'numeric', 'between:-180,180']],
            'map.default_zoom' => [9, ['required', 'integer', 'between:3,18']],
            'map.default_layer' => ['street', ['required', Rule::in(self::MAP_LAYERS)]],
            'map.satellite_enabled' => [true, ['required', 'boolean']],
            'map.topo_enabled' => [true, ['required', 'boolean']],
            'map.enable_3d' => [true, ['required', 'boolean']],

            'navigation.routing_enabled' => [true, ['required', 'boolean']],
            'navigation.live_enabled' => [true, ['required', 'boolean']],
            'navigation.default_profile' => ['driving', ['required', Rule::in(['driving', 'walking'])]],

            'reports.require_photo' => [false, ['required', 'boolean']],
            'reports.max_photos' => [$maxPhotos, ['required', 'integer', 'between:1,'.$maxPhotos]],
            'reports.max_photo_mb' => [$maxPhotoMegabytes, ['required', 'integer', 'between:1,'.$maxPhotoMegabytes]],
            'reports.min_description_length' => [15, ['required', 'integer', 'between:10,200']],

            'features.challenges' => [true, ['required', 'boolean']],
            'features.gamification' => [true, ['required', 'boolean']],
            'features.events' => [true, ['required', 'boolean']],
            // Clean-up photos and videos, and photo contest entries.
            'features.gallery' => [true, ['required', 'boolean']],
            // Residents' eco pets. They live on EcoPoints, so they also hide when gamification is off.
            'features.pets' => [true, ['required', 'boolean']],
            // The environmental risk grid on the public landing page.
            'features.public_risk_map' => [true, ['required', 'boolean']],

            'announcement.enabled' => [false, ['required', 'boolean']],
            'announcement.message' => [null, ['nullable', 'string', 'max:280']],
            'announcement.tone' => ['info', ['required', Rule::in(['info', 'attention'])]],

            'pagination.per_page' => [15, ['required', 'integer', 'between:10,50']],
        ];

        $definitions = [];

        foreach ($settings as $key => [$default, $rules]) {
            $definitions[$key] = self::define($key, $default, $rules);
        }

        foreach (self::THEME_COLORS as $color) {
            $definitions["theme.{$color}"] = self::define("theme.{$color}", null, $hexColor);
        }

        foreach (self::ASSET_SLOTS as $slot) {
            $definitions["branding.assets.{$slot}"] = self::define("branding.assets.{$slot}", null, ['nullable', 'array'], editable: false);
        }

        // Internal: who is told about report activity. Never sent to browsers.
        $definitions['notifications.notify_admins_on_submission'] = self::define('notifications.notify_admins_on_submission', true, ['required', 'boolean'], public: false);
        $definitions['notifications.notify_reporter_on_status_change'] = self::define('notifications.notify_reporter_on_status_change', true, ['required', 'boolean'], public: false);

        // Internal: whether MENRO staff and administrators must use two-factor to sign in
        // (when off, they are not asked for a code even if they set up an app).
        // The default follows ECOMAP_STAFF_TWO_FACTOR; accounts report the result as two_factor_required.
        $definitions['security.staff_two_factor'] = self::define('security.staff_two_factor', (bool) config('auth.two_factor.enforce_for_staff', true), ['required', 'boolean'], public: false);

        return $definitions;
    }

    /**
     * @param  array<int, mixed>  $rules
     * @return array{group: string, default: mixed, rules: array<int, mixed>, public: bool, editable: bool}
     */
    private static function define(string $key, mixed $default, array $rules, bool $public = true, bool $editable = true): array
    {
        return [
            'group' => strstr($key, '.', true) ?: $key,
            'default' => $default,
            'rules' => $rules,
            'public' => $public,
            'editable' => $editable,
        ];
    }
}
