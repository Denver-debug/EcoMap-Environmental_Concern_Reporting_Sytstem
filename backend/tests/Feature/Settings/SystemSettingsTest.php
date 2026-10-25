<?php

use App\Models\ActivityLog;
use App\Models\SystemSetting;
use App\Models\User;
use App\Services\SystemSettings;

describe('public settings', function () {
    it('serves defaults to signed-out visitors', function () {
        $this->getJson(route('api.settings.public'))
            ->assertOk()
            ->assertJsonPath('data.branding.name', 'EcoMap')
            ->assertJsonPath('data.branding.assets.primary_logo', null)
            ->assertJsonPath('data.theme.primary', null)
            ->assertJsonPath('data.appearance.default_mode', 'system')
            ->assertJsonPath('data.reports.max_photos', 5)
            ->assertJsonPath('data.features.challenges', true)
            ->assertJsonPath('data.map.layers.0.id', 'street');
    });

    it('never exposes private settings or provider credentials', function () {
        config(['ecomap.routing.driver' => 'openrouteservice', 'ecomap.routing.openrouteservice.key' => 'secret-ors-key']);

        $response = $this->getJson(route('api.settings.public'))->assertOk();

        expect($response->json('data'))->not->toHaveKey('notifications')
            ->and($response->getContent())->not->toContain('secret-ors-key')
            ->and($response->json('data.navigation.routing_available'))->toBeTrue();
    });

    it('applies stored values over the defaults', function () {
        SystemSetting::query()->create(['key' => 'branding.name', 'value' => 'Gloria EcoWatch']);

        $this->getJson(route('api.settings.public'))->assertJsonPath('data.branding.name', 'Gloria EcoWatch');
    });

    it('falls back to the default when a stored value is no longer valid', function () {
        SystemSetting::query()->create(['key' => 'reports.max_photos', 'value' => 40]);
        SystemSetting::query()->create(['key' => 'theme.primary', 'value' => 'not-a-colour']);

        $this->getJson(route('api.settings.public'))
            ->assertJsonPath('data.reports.max_photos', 5)
            ->assertJsonPath('data.theme.primary', null);
    });

    it('hides layers an administrator has switched off', function () {
        SystemSetting::query()->create(['key' => 'map.satellite_enabled', 'value' => false]);

        $layers = collect($this->getJson(route('api.settings.public'))->json('data.map.layers'))->pluck('id');

        expect($layers->all())->toBe(['street', 'topo']);
    });

    it('reports routing as unavailable when the driver is none', function () {
        config(['ecomap.routing.driver' => 'none']);

        $this->getJson(route('api.settings.public'))->assertJsonPath('data.navigation.routing_available', false);
    });

    it('sends an ETag so browsers can revalidate', function () {
        $etag = $this->getJson(route('api.settings.public'))->headers->get('ETag');

        expect($etag)->not->toBeNull();
        $this->getJson(route('api.settings.public'), ['If-None-Match' => $etag])->assertStatus(304);
    });
});

describe('settings service', function () {
    it('saves only changed values, audits them, and clears the cache', function () {
        $admin = User::factory()->systemAdmin()->create();
        $settings = app(SystemSettings::class);

        expect($settings->get('branding.tagline'))->toBe('Report. Respond. Restore.');

        $changed = $settings->update(['branding.tagline' => 'Clean rivers, clear skies', 'branding.name' => 'EcoMap'], $admin);

        expect($changed)->toBe(['branding.tagline'])
            ->and(app(SystemSettings::class)->get('branding.tagline'))->toBe('Clean rivers, clear skies')
            ->and(SystemSetting::query()->where('key', 'branding.tagline')->value('updated_by_id'))->toBe($admin->id);

        $log = ActivityLog::query()->where('action', 'settings.updated')->sole();
        expect($log->properties['changes']['branding.tagline'])->toBe(['from' => 'Report. Respond. Restore.', 'to' => 'Clean rivers, clear skies']);
    });

    it('removes the stored row when a value returns to its default', function () {
        $admin = User::factory()->systemAdmin()->create();
        $settings = app(SystemSettings::class);

        $settings->update(['features.challenges' => false], $admin);
        expect(SystemSetting::query()->where('key', 'features.challenges')->exists())->toBeTrue();

        $settings->reset('features', $admin);

        expect(SystemSetting::query()->where('key', 'features.challenges')->exists())->toBeFalse()
            ->and($settings->get('features.challenges'))->toBeTrue()
            ->and(ActivityLog::query()->where('action', 'settings.reset')->exists())->toBeTrue();
    });

    it('normalizes types so repeated saves are not recorded as changes', function () {
        $admin = User::factory()->systemAdmin()->create();
        $settings = app(SystemSettings::class);

        $settings->update(['map.default_zoom' => '11', 'theme.primary' => '#0A7A55'], $admin);

        expect($settings->get('map.default_zoom'))->toBe(11)
            ->and($settings->get('theme.primary'))->toBe('#0a7a55')
            ->and($settings->update(['map.default_zoom' => 11, 'theme.primary' => '#0a7a55'], $admin))->toBe([]);
    });
});
