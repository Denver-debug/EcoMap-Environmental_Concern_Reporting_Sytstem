<?php

use App\Enums\ConcernPriority;
use App\Enums\ConcernStatus;
use App\Models\ConcernCategory;
use App\Models\District;
use App\Models\EnvironmentalConcern;
use App\Models\Municipality;
use App\Models\User;

beforeEach(function () {
    ['municipality' => $this->municipality, 'office' => $this->office, 'barangay' => $this->barangay] = createTenant();
    ['municipality' => $this->foreignMunicipality] = createTenant();
    $this->admin = User::factory()->menroAdmin($this->office)->create();
    $this->category = ConcernCategory::factory()->create(['name' => 'Illegal Dumping', 'sort_order' => 1]);

    $make = fn (ConcernStatus $status, int $count, array $attributes = []) => EnvironmentalConcern::factory()
        ->count($count)
        ->inBarangay($this->barangay)
        ->withStatus($status)
        ->create(['concern_category_id' => $this->category->id, ...$attributes]);

    $make(ConcernStatus::Submitted, 2);
    $make(ConcernStatus::UnderVerification, 1);
    $make(ConcernStatus::Verified, 1);
    $make(ConcernStatus::Assigned, 1);
    $make(ConcernStatus::InProgress, 2);
    $make(ConcernStatus::Resolved, 3);
    $make(ConcernStatus::Rejected, 1);
    EnvironmentalConcern::factory()->inMunicipality($this->foreignMunicipality)->count(5)->create();
});

describe('dashboard', function () {
    it('counts each report once under its current status', function () {
        $response = $this->actingAs($this->admin)->getJson(route('api.menro.dashboard'));

        expect(collect($response->json('data.by_category'))->firstWhere('id', $this->category->id)['count'])->toBe(11);

        $response->assertOk()
            ->assertJsonPath('data.scope', 'municipality')
            ->assertJsonPath('data.stats.total', 11)
            ->assertJsonPath('data.stats.pending_verification', 3)
            ->assertJsonPath('data.stats.verified', 1)
            ->assertJsonPath('data.stats.assigned', 1)
            ->assertJsonPath('data.stats.in_progress', 2)
            ->assertJsonPath('data.stats.resolved', 3)
            ->assertJsonPath('data.stats.rejected', 1)
            ->assertJsonCount(8, 'data.recent');
    });

    it('lists reports that need attention with their reasons', function () {
        EnvironmentalConcern::factory()->inMunicipality($this->municipality)->create([
            'submitted_at' => now()->subDays(4),
            'concern_category_id' => $this->category->id,
        ]);
        EnvironmentalConcern::factory()->inMunicipality($this->municipality)->withStatus(ConcernStatus::Verified)->create([
            'priority' => ConcernPriority::High,
            'concern_category_id' => $this->category->id,
        ]);

        $response = $this->actingAs($this->admin)->getJson(route('api.menro.dashboard'))->assertOk();

        expect(collect($response->json('data.needs_attention'))->pluck('reasons')->flatten()->all())
            ->toContain('Verification overdue')
            ->toContain('High priority');
    });

    it('limits staff to the statistics of their assignments', function () {
        $staff = User::factory()->menroStaff($this->office)->create();
        EnvironmentalConcern::query()->where('status', ConcernStatus::InProgress)->limit(1)->update(['assigned_to_id' => $staff->id]);

        $this->actingAs($staff)->getJson(route('api.menro.dashboard'))
            ->assertOk()
            ->assertJsonPath('data.scope', 'assigned')
            ->assertJsonPath('data.stats.total', 1);
    });

    it('returns 403 for a municipality outside the user\'s offices', function () {
        $this->actingAs($this->admin)->getJson(route('api.menro.dashboard', ['municipality_id' => $this->foreignMunicipality->id]))
            ->assertForbidden();
    });

    it('flags demonstration data in scope', function () {
        EnvironmentalConcern::query()->where('municipality_id', $this->municipality->id)->limit(1)->update(['is_demo' => true]);

        $this->actingAs($this->admin)->getJson(route('api.menro.dashboard'))->assertJsonPath('data.contains_demo_data', true);
    });
});

describe('analytics', function () {
    it('summarises the municipality by status, barangay, and month', function () {
        $this->actingAs($this->admin)->getJson(route('api.menro.analytics'))
            ->assertOk()
            ->assertJsonPath('data.totals.total', 11)
            ->assertJsonPath('data.by_barangay.0.id', $this->barangay->id)
            ->assertJsonPath('data.by_barangay.0.count', 11)
            ->assertJsonPath('data.by_barangay.0.resolved', 3)
            ->assertJsonCount(6, 'data.monthly')
            ->assertJsonPath('data.can_export', true);
    });

    it('measures time to verification', function () {
        EnvironmentalConcern::query()->where('municipality_id', $this->municipality->id)->whereNotNull('verified_at')->update([
            'submitted_at' => now()->subHours(10),
            'verified_at' => now()->subHours(4),
        ]);

        $this->actingAs($this->admin)->getJson(route('api.menro.analytics'))
            ->assertOk()
            ->assertJsonPath('data.response_times.verification.median_hours', 6);
    });

    it('lets a district administrator view aggregates without exporting', function () {
        $district = District::factory()->create();
        $this->municipality->forceFill(['province_id' => $district->province_id, 'district_id' => $district->id])->save();
        $districtAdmin = User::factory()->districtAdmin($district)->create();

        $this->actingAs($districtAdmin)->getJson(route('api.menro.analytics', ['municipality_id' => $this->municipality->id]))
            ->assertOk()
            ->assertJsonPath('data.can_export', false);
        $this->actingAs($districtAdmin)->getJson(route('api.menro.analytics', ['municipality_id' => $this->foreignMunicipality->id]))
            ->assertForbidden();
        $this->actingAs($districtAdmin)->get(route('api.menro.analytics.export'))->assertForbidden();
    });

    it('exports scoped report rows as CSV without reporter details', function () {
        $reporter = EnvironmentalConcern::query()->where('municipality_id', $this->municipality->id)->firstOrFail()->reporter;

        $response = $this->actingAs($this->admin)->get(route('api.menro.analytics.export'));

        $response->assertOk()->assertHeader('Content-Type', 'text/csv; charset=UTF-8');
        $csv = $response->streamedContent();
        $lines = array_filter(explode("\n", trim($csv)));

        expect(count($lines))->toBe(12)
            ->and($csv)->toContain('Reference,Category,Barangay')
            ->not->toContain($reporter->email)
            ->not->toContain($reporter->name);
    });

    it('neutralises spreadsheet formulas in exported cells', function () {
        $formula = ConcernCategory::factory()->create(['name' => '=HYPERLINK("http://evil")']);
        EnvironmentalConcern::factory()->inMunicipality($this->municipality)->create(['concern_category_id' => $formula->id]);

        $csv = $this->actingAs($this->admin)->get(route('api.menro.analytics.export'))->streamedContent();

        expect($csv)->toContain("'=HYPERLINK");
    });
});

describe('district overview', function () {
    it('compares only the municipalities in the administrator\'s district', function () {
        $district = District::factory()->create();
        $this->municipality->forceFill(['province_id' => $district->province_id, 'district_id' => $district->id])->save();
        Municipality::factory()->inDistrict($district)->inactive()->create(['name' => 'Not Yet Onboarded']);
        $districtAdmin = User::factory()->districtAdmin($district)->create();

        $response = $this->actingAs($districtAdmin)->getJson(route('api.district.overview'))
            ->assertOk()
            ->assertJsonPath('data.totals.municipalities', 2)
            ->assertJsonPath('data.totals.onboarded', 1)
            ->assertJsonPath('data.totals.total', 11);

        expect(collect($response->json('data.municipalities'))->pluck('id'))->not->toContain($this->foreignMunicipality->id)
            ->and($response->getContent())->not->toContain('@');
    });

    it('returns 403 to MENRO administrators', function () {
        $this->actingAs($this->admin)->getJson(route('api.district.overview'))->assertForbidden();
    });
});
