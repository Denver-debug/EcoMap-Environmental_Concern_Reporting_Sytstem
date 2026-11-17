<?php

namespace App\Services;

use App\Models\Municipality;
use App\Models\SystemSetting;
use App\Models\User;
use App\Support\SettingsRegistry;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;

/**
 * Platform settings: registry defaults overlaid with what system
 * administrators have saved. Stored rows are cached until the next change;
 * a stored value that no longer passes its rules falls back to the default.
 */
class SystemSettings
{
    private const CACHE_KEY = 'system_settings';

    /**
     * @var array<string, mixed>|null
     */
    private ?array $resolved = null;

    public function __construct(private readonly ActivityLogger $activity) {}

    /**
     * Every setting, keyed by its dotted name.
     *
     * @return array<string, mixed>
     */
    public function all(): array
    {
        if ($this->resolved !== null) {
            return $this->resolved;
        }

        /** @var array<string, mixed> $stored */
        $stored = Cache::rememberForever(self::CACHE_KEY, fn () => SystemSetting::query()->pluck('value', 'key')->all());

        $values = [];

        foreach (SettingsRegistry::definitions() as $key => $definition) {
            $values[$key] = array_key_exists($key, $stored) && $this->passes($stored[$key], $definition['rules'])
                ? $stored[$key]
                : $definition['default'];
        }

        return $this->resolved = $values;
    }

    public function get(string $key): mixed
    {
        SettingsRegistry::definition($key);

        return $this->all()[$key];
    }

    public function enabled(string $key): bool
    {
        return (bool) $this->get($key);
    }

    /**
     * Whether in-app road routing can be offered right now.
     */
    public function routingAvailable(): bool
    {
        $driver = config('ecomap.routing.driver');

        return $this->enabled('navigation.routing_enabled')
            && in_array($driver, ['osrm', 'openrouteservice'], true)
            && ($driver !== 'openrouteservice' || filled(config('ecomap.routing.openrouteservice.key')));
    }

    public function geocodingAvailable(): bool
    {
        return config('ecomap.geocoding.driver') === 'nominatim';
    }

    /**
     * The subset of settings safe for anyone, including signed-out visitors:
     * no notification rules, no provider credentials, no audit details.
     *
     * @return array<string, mixed>
     */
    public function public(): array
    {
        $values = $this->all();
        $public = [];

        foreach (SettingsRegistry::definitions() as $key => $definition) {
            if ($definition['public'] && ! str_starts_with($key, 'branding.assets.')) {
                Arr::set($public, $key, $values[$key]);
            }
        }

        foreach (SettingsRegistry::ASSET_SLOTS as $slot) {
            $public['branding']['assets'][$slot] = $this->assetUrl($slot, $values["branding.assets.{$slot}"]);
        }

        $threeD = (array) config('ecomap.map.three_d');
        $threeDConfigured = filled($threeD['style_url'] ?? null);

        $public['map'] = [
            'default_center' => ['lat' => (float) $values['map.default_center_lat'], 'lng' => (float) $values['map.default_center_lng']],
            'default_zoom' => (int) $values['map.default_zoom'],
            'default_layer' => $values['map.default_layer'],
            'layers' => $this->availableLayers($values),
            'enable_3d' => $values['map.enable_3d'] && $threeDConfigured,
            'three_d' => $threeDConfigured ? [
                'style_url' => $threeD['style_url'],
                'terrain_url' => $threeD['terrain_url'] ?: null,
                'terrain_encoding' => $threeD['terrain_encoding'] ?? 'terrarium',
                'terrain_attribution' => $threeD['terrain_attribution'] ?? null,
            ] : null,
            'geocoding_available' => $this->geocodingAvailable(),
            // The initial deployment office: the landing page's live map opens on it.
            'default_municipality_id' => Municipality::query()->active()->where('slug', config('ecomap.default_municipality_slug'))->value('id'),
        ];

        $public['navigation']['routing_available'] = $this->routingAvailable();

        // Sign-in options that depend on server credentials, and the
        // password rules, so forms can explain them before submitting.
        $public['auth'] = [
            'google' => GoogleAccounts::configured(),
            // Firebase web configuration for the Google popup (public values); null while off.
            'firebase' => FirebaseTokens::webConfig(),
            // Cloudflare Turnstile site key (public); null while the check is off.
            'captcha' => Turnstile::siteKey(),
            'password' => [
                'min_length' => (int) config('auth.password_policy.min_length'),
                'max_length' => (int) config('auth.password_policy.max_length'),
            ],
        ];

        return $public;
    }

    /**
     * When and by whom each stored setting was last changed.
     *
     * @return array<string, array{updated_at: string|null, updated_by: string|null}>
     */
    public function changeLog(): array
    {
        return SystemSetting::query()
            ->with('updatedBy:id,name')
            ->get()
            ->mapWithKeys(fn (SystemSetting $setting) => [$setting->key => [
                'updated_at' => $setting->updated_at?->toIso8601String(),
                'updated_by' => $setting->updatedBy?->name,
            ]])
            ->all();
    }

    /**
     * Save validated values. Only real changes are written and audited.
     *
     * @param  array<string, mixed>  $values
     * @return list<string> The keys that changed.
     */
    public function update(array $values, User $actor, string $action = 'settings.updated'): array
    {
        $current = $this->all();
        $changes = [];

        foreach ($values as $key => $value) {
            $definition = SettingsRegistry::definition($key);
            $value = $this->normalize($value, $definition['rules']);

            if ($value !== $current[$key]) {
                $changes[$key] = ['from' => $current[$key], 'to' => $value];
            }
        }

        if ($changes === []) {
            return [];
        }

        DB::transaction(function () use ($changes, $actor, $action) {
            foreach ($changes as $key => $change) {
                if ($change['to'] === SettingsRegistry::definition($key)['default']) {
                    SystemSetting::query()->where('key', $key)->delete();
                } else {
                    SystemSetting::query()->updateOrCreate(['key' => $key], ['value' => $change['to'], 'updated_by_id' => $actor->id]);
                }
            }

            $this->activity->log($action, null, ['changes' => $this->summarize($changes)], $actor);
        });

        $this->flush();

        return array_keys($changes);
    }

    /**
     * Restore a group's editable settings to their defaults. Uploaded images
     * are kept; they are removed one at a time.
     *
     * @return list<string> The keys that changed.
     */
    public function reset(string $group, User $actor): array
    {
        $defaults = [];

        foreach (SettingsRegistry::editableKeys($group) as $key) {
            $defaults[$key] = SettingsRegistry::definition($key)['default'];
        }

        return $this->update($defaults, $actor, 'settings.reset');
    }

    public function flush(): void
    {
        Cache::forget(self::CACHE_KEY);
        $this->resolved = null;
    }

    /**
     * @param  array<string, mixed>  $values
     * @return list<array{id: string, label: string, url: string, attribution: string, max_native_zoom: int}>
     */
    private function availableLayers(array $values): array
    {
        $layers = [];

        foreach ((array) config('ecomap.map.layers') as $id => $layer) {
            $enabled = match ($id) {
                'satellite' => (bool) $values['map.satellite_enabled'],
                'topo' => (bool) $values['map.topo_enabled'],
                default => true,
            };

            if ($enabled && filled($layer['url'] ?? null)) {
                $layers[] = [
                    'id' => (string) $id,
                    'label' => (string) $layer['label'],
                    'url' => (string) $layer['url'],
                    'attribution' => (string) ($layer['attribution'] ?? ''),
                    'max_native_zoom' => (int) ($layer['max_native_zoom'] ?? 19),
                ];
            }
        }

        return $layers;
    }

    private function assetUrl(string $slot, mixed $asset): ?string
    {
        if (! is_array($asset) || ! isset($asset['path'], $asset['version'])) {
            return null;
        }

        return route('api.branding.show', ['slot' => $slot, 'v' => $asset['version']], absolute: false);
    }

    /**
     * @param  array<int, mixed>  $rules
     */
    private function passes(mixed $value, array $rules): bool
    {
        return Validator::make(['value' => $value], ['value' => $rules])->passes();
    }

    /**
     * Store values with consistent types so change detection is exact.
     *
     * @param  array<int, mixed>  $rules
     */
    private function normalize(mixed $value, array $rules): mixed
    {
        if (is_string($value)) {
            $value = trim($value);

            if ($value === '') {
                return null;
            }
        }

        if ($value === null) {
            return null;
        }

        return match (true) {
            in_array('boolean', $rules, true) => filter_var($value, FILTER_VALIDATE_BOOLEAN),
            in_array('integer', $rules, true) => (int) $value,
            in_array('numeric', $rules, true) => (float) $value,
            is_string($value) && str_starts_with($value, '#') => Str::lower($value),
            default => $value,
        };
    }

    /**
     * Audit-friendly change list: long text is reduced to its length.
     *
     * @param  array<string, array{from: mixed, to: mixed}>  $changes
     * @return array<string, array{from: mixed, to: mixed}>
     */
    private function summarize(array $changes): array
    {
        return array_map(fn (array $change) => array_map(
            fn (mixed $value) => match (true) {
                is_string($value) && mb_strlen($value) > 80 => '['.mb_strlen($value).' characters]',
                is_array($value) => isset($value['path']) ? '[image]' : $value,
                default => $value,
            },
            $change,
        ), $changes);
    }
}
