<?php

use App\Models\ActivityLog;
use App\Models\Municipality;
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

    it('names the default municipality the landing map opens on', function () {
        $gloria = Municipality::factory()->create(['slug' => config('ecomap.default_municipality_slug')]);
        Municipality::factory()->create(['name' => 'Aaa Demo Town', 'slug' => 'demo-town']);

        $this->getJson(route('api.settings.public'))->assertJsonPath('data.map.default_municipality_id', $gloria->id);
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
        // MySQL's JSON type may reorder keys, so compare contents only.
        expect($log->properties['changes']['branding.tagline'])->toEqual(['from' => 'Report. Respond. Restore.', 'to' => 'Clean rivers, clear skies']);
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

describe('administration', function () {
    beforeEach(function () {
        ['office' => $this->office] = createTenant();
        $this->admin = User::factory()->systemAdmin()->create();
    });

    it('lets system administrators read every setting with defaults and history', function () {
        $this->actingAs($this->admin)->getJson(route('api.admin.settings.show'))
            ->assertOk()
            ->assertJsonPath('data.values.branding.name', 'EcoMap')
            ->assertJsonPath('data.values.notifications.notify_admins_on_submission', true)
            ->assertJsonPath('data.defaults.reports.max_photos', 5)
            ->assertJsonPath('data.theme_defaults.primary', '#05825a')
            ->assertJsonPath('data.services.routing_driver', config('ecomap.routing.driver'));
    });

    it('saves a partial change and records who made it', function () {
        $response = $this->actingAs($this->admin)->putJson(route('api.admin.settings.update'), [
            'branding' => ['name' => 'Gloria EcoWatch', 'contact_email' => 'menro@gloria.gov.ph'],
            'theme' => ['primary' => '#0B6E4F'],
            'features' => ['challenges' => false],
        ]);

        $response->assertOk()
            ->assertJsonPath('data.values.branding.name', 'Gloria EcoWatch')
            ->assertJsonPath('data.values.theme.primary', '#0b6e4f');
        expect($response->json('meta.changed'))->toEqualCanonicalizing(['branding.name', 'branding.contact_email', 'theme.primary', 'features.challenges']);

        $changes = $this->actingAs($this->admin)->getJson(route('api.admin.settings.show'))->json('data.changes');
        expect($changes['branding.name']['updated_by'])->toBe($this->admin->name);

        $this->getJson(route('api.settings.public'))
            ->assertJsonPath('data.branding.name', 'Gloria EcoWatch')
            ->assertJsonPath('data.features.challenges', false);

        expect(ActivityLog::query()->where('action', 'settings.updated')->where('actor_id', $this->admin->id)->exists())->toBeTrue();
    });

    it('ignores keys that are not editable settings', function () {
        $this->actingAs($this->admin)->putJson(route('api.admin.settings.update'), [
            'branding' => ['assets' => ['primary_logo' => ['path' => '../../.env']]],
            'app' => ['key' => 'base64:stolen'],
        ])->assertOk()->assertJsonPath('meta.changed', []);
    });

    it('validates values and their ranges', function (array $payload, string $field) {
        $this->actingAs($this->admin)->putJson(route('api.admin.settings.update'), $payload)
            ->assertUnprocessable()
            ->assertJsonValidationErrors([$field]);
    })->with([
        'blank name' => [['branding' => ['name' => '']], 'branding.name'],
        'bad colour' => [['theme' => ['primary' => 'green']], 'theme.primary'],
        'zoom out of range' => [['map' => ['default_zoom' => 30]], 'map.default_zoom'],
        'too many photos' => [['reports' => ['max_photos' => 9]], 'reports.max_photos'],
        'unknown layer' => [['map' => ['default_layer' => 'night']], 'map.default_layer'],
        'invalid email' => [['branding' => ['contact_email' => 'not-an-email']], 'branding.contact_email'],
        'empty announcement' => [['announcement' => ['enabled' => true]], 'announcement.message'],
    ]);

    it('refuses colours that would make text or buttons unreadable', function () {
        $this->actingAs($this->admin)->putJson(route('api.admin.settings.update'), [
            // #7a7a7a reads poorly with both white and dark button text.
            'theme' => ['text' => '#c8d0cc', 'primary' => '#7a7a7a', 'secondary' => '#a7f0cd'],
        ])->assertUnprocessable()
            ->assertJsonValidationErrors(['theme.text', 'theme.primary', 'theme.secondary']);

        // Judged against the saved palette: a light background needs dark text.
        $this->actingAs($this->admin)->putJson(route('api.admin.settings.update'), ['theme' => ['background' => '#1a1a1a']])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['theme.text']);
    });

    it('restores a group to its defaults', function () {
        $this->actingAs($this->admin)->putJson(route('api.admin.settings.update'), ['map' => ['default_zoom' => 12]])->assertOk();

        $this->actingAs($this->admin)->postJson(route('api.admin.settings.reset'), ['group' => 'map'])
            ->assertOk()
            ->assertJsonPath('data.values.map.default_zoom', 9)
            ->assertJsonPath('meta.changed', ['map.default_zoom']);

        $this->actingAs($this->admin)->postJson(route('api.admin.settings.reset'), ['group' => 'secrets'])->assertUnprocessable();
    });

    it('is refused to MENRO administrators and community members', function () {
        $menroAdmin = User::factory()->menroAdmin($this->office)->create();
        $resident = User::factory()->create();

        foreach ([$menroAdmin, $resident] as $user) {
            $this->actingAs($user)->getJson(route('api.admin.settings.show'))->assertForbidden();
            $this->actingAs($user)->putJson(route('api.admin.settings.update'), ['branding' => ['name' => 'Hacked']])->assertForbidden();
            $this->actingAs($user)->postJson(route('api.admin.settings.reset'), ['group' => 'branding'])->assertForbidden();
        }

        $this->app['auth']->forgetGuards();
        $this->putJson(route('api.admin.settings.update'), ['branding' => ['name' => 'Hacked']])->assertUnauthorized();
        expect(app(SystemSettings::class)->get('branding.name'))->toBe('EcoMap');
    });
});
