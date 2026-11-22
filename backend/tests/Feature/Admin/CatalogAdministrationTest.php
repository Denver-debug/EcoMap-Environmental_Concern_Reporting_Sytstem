<?php

use App\Enums\PointEvent;
use App\Models\ActivityLog;
use App\Models\ConcernCategory;
use App\Models\User;
use App\Services\PointLedger;

beforeEach(function () {
    ['municipality' => $this->municipality, 'office' => $this->office] = createTenant();
    ['municipality' => $this->foreignMunicipality] = createTenant();
    $this->systemAdmin = User::factory()->systemAdmin()->create();
    $this->menroAdmin = User::factory()->menroAdmin($this->office)->create();
});

describe('categories', function () {
    it('lets a system administrator add and deactivate categories', function () {
        $this->actingAs($this->systemAdmin)->postJson(route('api.admin.categories.store'), [
            'name' => 'Mangrove Cutting',
            'description' => 'Unauthorized cutting of mangroves',
            'icon' => 'trees',
            'sort_order' => 7,
            'is_active' => true,
        ])->assertCreated()->assertJsonPath('data.slug', 'mangrove-cutting');

        $category = ConcernCategory::query()->where('slug', 'mangrove-cutting')->sole();

        $this->actingAs($this->systemAdmin)->putJson(route('api.admin.categories.update', $category), [
            'name' => 'Mangrove Cutting',
            'sort_order' => 7,
            'is_active' => false,
        ])->assertOk()->assertJsonPath('data.is_active', false);

        $this->getJson(route('api.categories.index'))->assertJsonCount(0, 'data');
    });

    it('returns 403 to MENRO administrators', function () {
        $this->actingAs($this->menroAdmin)->postJson(route('api.admin.categories.store'), [
            'name' => 'Anything',
            'sort_order' => 1,
            'is_active' => true,
        ])->assertForbidden();
    });
});

describe('badges', function () {
    it('lets a system administrator configure a badge', function () {
        $this->actingAs($this->systemAdmin)->postJson(route('api.admin.badges.store'), [
            'name' => 'River Keeper',
            'description' => 'Five verified water pollution reports',
            'icon' => 'droplets',
            'criteria_type' => 'verified_reports',
            'threshold' => 5,
            'is_active' => true,
        ])->assertCreated()->assertJsonPath('data.threshold', 5);
    });
});

describe('point rules', function () {
    it('lets a MENRO administrator set their municipality\'s verification reward', function () {
        $this->actingAs($this->menroAdmin)->putJson(route('api.admin.point-rules.upsert'), [
            'municipality_id' => $this->municipality->id,
            'event' => 'report_verified',
            'points' => 30,
            'is_active' => true,
        ])->assertOk();

        expect(app(PointLedger::class)->pointsFor(PointEvent::ReportVerified, $this->municipality->id))->toBe(30)
            ->and(app(PointLedger::class)->pointsFor(PointEvent::ReportVerified, $this->foreignMunicipality->id))->toBe(25);
    });

    it('returns 403 when a MENRO administrator changes the platform rule or another municipality', function () {
        $this->actingAs($this->menroAdmin)->putJson(route('api.admin.point-rules.upsert'), [
            'event' => 'report_verified',
            'points' => 100,
            'is_active' => true,
        ])->assertForbidden();

        $this->actingAs($this->menroAdmin)->putJson(route('api.admin.point-rules.upsert'), [
            'municipality_id' => $this->foreignMunicipality->id,
            'event' => 'report_verified',
            'points' => 100,
            'is_active' => true,
        ])->assertForbidden();
    });
});

describe('point adjustments', function () {
    it('records an audited adjustment for a resident of the municipality', function () {
        $resident = User::factory()->community($this->municipality)->create();

        $this->actingAs($this->menroAdmin)->postJson(route('api.admin.point-adjustments.store'), [
            'user_id' => $resident->id,
            'points' => 15,
            'reason' => 'Coastal cleanup volunteer recognition',
        ])->assertCreated()->assertJsonPath('data.balance', 15);

        expect(ActivityLog::query()->where('action', 'points.adjusted')->exists())->toBeTrue();
    });

    it('returns 403 for residents of another municipality', function () {
        $outsider = User::factory()->community($this->foreignMunicipality)->create();

        $this->actingAs($this->menroAdmin)->postJson(route('api.admin.point-adjustments.store'), [
            'user_id' => $outsider->id,
            'points' => 15,
            'reason' => 'Should not be allowed',
        ])->assertForbidden();
    });

    it('pages the adjustment history', function () {
        $resident = User::factory()->community($this->municipality)->create();
        foreach (range(1, 3) as $attempt) {
            $this->actingAs($this->menroAdmin)->postJson(route('api.admin.point-adjustments.store'), [
                'user_id' => $resident->id,
                'points' => $attempt,
                'reason' => "Recognition number {$attempt}",
            ])->assertCreated();
        }

        $this->actingAs($this->menroAdmin)->getJson(route('api.admin.point-adjustments.index', ['per_page' => 2]))
            ->assertOk()
            ->assertJsonCount(2, 'data')
            ->assertJsonPath('data.0.points', 3)
            ->assertJsonPath('meta.last_page', 2)
            ->assertJsonPath('meta.total', 3);
    });

    it('requires a reason and a non-zero amount', function () {
        $resident = User::factory()->community($this->municipality)->create();

        $this->actingAs($this->menroAdmin)->postJson(route('api.admin.point-adjustments.store'), [
            'user_id' => $resident->id,
            'points' => 0,
        ])->assertUnprocessable()->assertJsonValidationErrors(['points', 'reason']);
    });
});

describe('activity logs', function () {
    it('scopes the audit trail to the MENRO administrator\'s municipality', function () {
        ActivityLog::query()->create(['action' => 'concern.submitted', 'municipality_id' => $this->municipality->id]);
        ActivityLog::query()->create(['action' => 'concern.submitted', 'municipality_id' => $this->foreignMunicipality->id]);

        $this->actingAs($this->menroAdmin)->getJson(route('api.admin.activity-logs.index'))
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.ip_address', null);

        $this->actingAs($this->systemAdmin)->getJson(route('api.admin.activity-logs.index'))
            ->assertOk()
            ->assertJsonCount(2, 'data');
    });
});

it('returns the platform overview only to system administrators', function () {
    $this->actingAs($this->systemAdmin)->getJson(route('api.admin.overview'))
        ->assertOk()
        ->assertJsonPath('data.municipalities.active', 2)
        ->assertJsonCount(12, 'data.monthly')
        ->assertJsonCount(12, 'data.registrations')
        ->assertJsonStructure(['data' => ['month_to_date' => ['submitted' => ['current', 'previous']], 'by_category', 'response_times' => ['resolution']]]);

    $this->actingAs($this->menroAdmin)->getJson(route('api.admin.overview'))->assertForbidden();
});

it('lets a MENRO administrator update their office details', function () {
    $this->actingAs($this->menroAdmin)->putJson(route('api.menro.office.update'), [
        'name' => 'MENRO Gloria',
        'email' => 'menro@gloria.example.org',
        'phone' => '0917 000 0000',
    ])->assertOk()->assertJsonPath('data.office.email', 'menro@gloria.example.org');
});

it('lists residents of the administrator municipality with their balances', function () {
    $resident = User::factory()->community($this->municipality)->create(['name' => 'Ana Reyes']);
    User::factory()->community($this->foreignMunicipality)->create(['name' => 'Ana Outsider']);
    User::factory()->menroStaff($this->office)->create(['name' => 'Ana Staff']);
    app(PointLedger::class)->adjust($resident, 15, 'Recognition', $this->systemAdmin);

    $this->actingAs($this->menroAdmin)->getJson(route('api.menro.residents.index', ['search' => 'Ana']))
        ->assertOk()
        ->assertJsonCount(1, 'data')
        ->assertJsonPath('data.0.id', $resident->id)
        ->assertJsonPath('data.0.balance', 15);
});

describe('category colours', function () {
    it('accepts a colour that keeps white map symbols readable', function () {
        $category = ConcernCategory::factory()->create();

        $this->actingAs($this->systemAdmin)->putJson(route('api.admin.categories.update', $category), [
            'name' => $category->name,
            'sort_order' => 1,
            'is_active' => true,
            'color' => '#1570B3',
        ])->assertOk()->assertJsonPath('data.color', '#1570B3');
    });

    it('rejects colours that are malformed or too light for white symbols', function (string $color) {
        $category = ConcernCategory::factory()->create();

        $this->actingAs($this->systemAdmin)->putJson(route('api.admin.categories.update', $category), [
            'name' => $category->name,
            'sort_order' => 1,
            'is_active' => true,
            'color' => $color,
        ])->assertUnprocessable()->assertJsonValidationErrors(['color']);
    })->with(['#ffe58a', 'blue', '#12345']);
});
