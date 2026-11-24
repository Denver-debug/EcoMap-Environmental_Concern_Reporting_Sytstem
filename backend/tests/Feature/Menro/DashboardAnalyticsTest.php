<?php

use App\Enums\ConcernPriority;
use App\Enums\ConcernStatus;
use App\Enums\PointTransactionType;
use App\Models\Barangay;
use App\Models\Challenge;
use App\Models\ConcernCategory;
use App\Models\District;
use App\Models\EcoPointTransaction;
use App\Models\EnvironmentalConcern;
use App\Models\Municipality;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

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

describe('dashboard insights', function () {
    it('summarises trends, backlog age, and response compliance', function () {
        EnvironmentalConcern::factory()->inBarangay($this->barangay)->create([
            'concern_category_id' => $this->category->id,
            'submitted_at' => now()->subDays(10),
        ]);

        $response = $this->actingAs($this->admin)->getJson(route('api.menro.dashboard.insights'))->assertOk();

        $aging = collect($response->json('data.aging'))->pluck('count', 'key');
        expect($aging['under_2_days'])->toBe(7)
            ->and($aging['1_2_weeks'])->toBe(1)
            ->and($aging->sum())->toBe(8);

        expect($response->json('data.monthly'))->toHaveCount(12)
            ->and(collect($response->json('data.monthly'))->last()['submitted'])->toBeGreaterThanOrEqual(11)
            ->and($response->json('data.response_trend'))->toHaveCount(12);

        $response
            ->assertJsonPath('data.month_to_date.resolved.current', 3)
            ->assertJsonPath('data.verification_compliance.count', 7)
            ->assertJsonPath('data.verification_compliance.on_time', 7)
            ->assertJsonPath('data.category_shift.0.id', $this->category->id)
            ->assertJsonPath('data.category_shift.0.current', 12)
            ->assertJsonPath('data.top_barangays.0.id', $this->barangay->id)
            ->assertJsonPath('data.top_barangays.0.count', 12);
    });

    it('shows administrators the ongoing workload of each person, including idle staff', function () {
        $busy = User::factory()->menroStaff($this->office)->create(['name' => 'Busy Staff']);
        $idle = User::factory()->menroStaff($this->office)->create(['name' => 'Idle Staff']);
        EnvironmentalConcern::query()->where('municipality_id', $this->municipality->id)
            ->whereIn('status', [ConcernStatus::Assigned, ConcernStatus::InProgress])
            ->update(['assigned_to_id' => $busy->id]);

        $workload = collect($this->actingAs($this->admin)->getJson(route('api.menro.dashboard.insights'))->assertOk()->json('data.workload'))->keyBy('id');

        expect($workload[$busy->id]['open'])->toBe(3)
            ->and($workload[$idle->id]['open'])->toBe(0);
    });

    it('withholds staff workload from staff', function () {
        $staff = User::factory()->menroStaff($this->office)->create();

        $this->actingAs($staff)->getJson(route('api.menro.dashboard.insights'))
            ->assertOk()
            ->assertJsonPath('data.workload', null);
    });

    it('returns 403 for a municipality outside the user\'s offices', function () {
        $this->actingAs($this->admin)->getJson(route('api.menro.dashboard.insights', ['municipality_id' => $this->foreignMunicipality->id]))
            ->assertForbidden();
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

    it('compares the period with the same length of time just before it', function () {
        EnvironmentalConcern::factory()->inBarangay($this->barangay)->withStatus(ConcernStatus::Resolved)->create([
            'concern_category_id' => $this->category->id,
            'submitted_at' => now()->subDays(40),
        ]);
        // Before the previous period too: counted in neither.
        EnvironmentalConcern::factory()->inBarangay($this->barangay)->create([
            'concern_category_id' => $this->category->id,
            'submitted_at' => now()->subDays(75),
        ]);

        $timezone = $this->municipality->timezone;
        $from = now($timezone)->subDays(29)->toDateString();
        $to = now($timezone)->toDateString();

        $response = $this->actingAs($this->admin)->getJson(route('api.menro.analytics', ['from' => $from, 'to' => $to]))->assertOk();

        $response
            ->assertJsonPath('data.totals.total', 11)
            ->assertJsonPath('data.previous.totals.total', 1)
            ->assertJsonPath('data.previous.totals.resolved', 1);

        expect(CarbonImmutable::parse($response->json('data.previous.period.to'))->setTimezone($timezone)->toDateString())
            ->toBe(now($timezone)->subDays(30)->toDateString())
            ->and(CarbonImmutable::parse($response->json('data.previous.period.from'))->setTimezone($timezone)->toDateString())
            ->toBe(now($timezone)->subDays(59)->toDateString());
    });

    it('groups nearby verified reports into hotspots with their leading barangay and category', function () {
        ['municipality' => $municipality, 'office' => $office, 'barangay' => $barangay] = createTenant();
        $second = Barangay::factory()->create(['municipality_id' => $municipality->id]);
        $water = ConcernCategory::factory()->create(['name' => 'Water Pollution']);
        $at = fn (Barangay $in, ConcernCategory $category, float $lat, float $lng, ConcernStatus $status = ConcernStatus::Verified) => EnvironmentalConcern::factory()
            ->inBarangay($in)
            ->withStatus($status)
            ->create(['concern_category_id' => $category->id, 'latitude' => $lat, 'longitude' => $lng]);

        $at($barangay, $this->category, 12.9709, 121.4790);
        // Not verified: these never make a location recurring.
        $at($barangay, $water, 12.9710, 121.4790, ConcernStatus::Duplicate);
        $at($barangay, $water, 12.9710, 121.4791, ConcernStatus::Rejected);
        $at($barangay, $water, 12.9711, 121.4790, ConcernStatus::Submitted);
        $at($barangay, $water, 12.9601, 121.4601, ConcernStatus::Duplicate);
        $at($barangay, $this->category, 12.9711, 121.4791);
        $at($second, $water, 12.9712, 121.4789);
        $at($second, $water, 12.9809, 121.4690);
        $at($second, $this->category, 12.9811, 121.4691);
        $at($barangay, $water, 12.9600, 121.4600);

        $this->actingAs(User::factory()->menroAdmin($office)->create())
            ->getJson(route('api.menro.analytics', ['municipality_id' => $municipality->id]))
            ->assertOk()
            ->assertJsonCount(2, 'data.hotspots')
            ->assertJsonPath('data.hotspots.0.count', 3)
            ->assertJsonPath('data.hotspots.0.lat', 12.9711)
            ->assertJsonPath('data.hotspots.0.lng', 121.479)
            ->assertJsonPath('data.hotspots.0.barangay', $barangay->name)
            ->assertJsonPath('data.hotspots.0.top_category', 'Illegal Dumping')
            ->assertJsonPath('data.hotspots.1.count', 2)
            ->assertJsonPath('data.hotspots.1.barangay', $second->name)
            ->assertJsonPath('data.hotspots.1.top_category', 'Water Pollution');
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

        expect(collect($response->json('data.monthly'))->sum('submitted'))->toBe(11)
            ->and(collect($response->json('data.municipalities'))->pluck('id'))->not->toContain($this->foreignMunicipality->id)
            ->and($response->getContent())->not->toContain('@');
    });

    it('reports resolution time, participants, and active challenges per municipality', function () {
        $district = District::factory()->create();
        $this->municipality->forceFill(['province_id' => $district->province_id, 'district_id' => $district->id])->save();
        $districtAdmin = User::factory()->districtAdmin($district)->create();

        EnvironmentalConcern::query()->where('municipality_id', $this->municipality->id)->where('status', ConcernStatus::Resolved)->update([
            'submitted_at' => now()->subHours(30),
            'verified_at' => now()->subHours(28),
            'resolved_at' => now()->subHours(10),
        ]);
        $residents = User::factory()->community($this->municipality)->count(2)->create();
        foreach ([$residents[0], $residents[0], $residents[1]] as $index => $resident) {
            EcoPointTransaction::query()->create([
                'user_id' => $resident->id,
                'municipality_id' => $this->municipality->id,
                'points' => 25,
                'type' => PointTransactionType::ReportVerified,
                'reason' => 'Verified report',
                'idempotency_key' => "comparison-test:{$index}",
                'created_at' => now(),
            ]);
        }
        Challenge::factory()->forMunicipality($this->municipality)->active()->create();
        Challenge::factory()->forMunicipality($this->municipality)->create();

        $row = collect($this->actingAs($districtAdmin)->getJson(route('api.district.overview'))->assertOk()->json('data.municipalities'))
            ->firstWhere('id', $this->municipality->id);

        expect($row)->toMatchArray([
            'total' => 11,
            'pending_verification' => 3,
            'ongoing' => 4,
            'resolved' => 3,
            'not_accepted' => 1,
            'resolution_rate' => 30.0,
            'median_resolution_hours' => 20.0,
            'participants' => 2,
            'active_challenges' => 1,
        ]);
    });

    it('compares municipalities with a fixed number of queries', function () {
        $district = District::factory()->create();
        $this->municipality->forceFill(['province_id' => $district->province_id, 'district_id' => $district->id])->save();
        $districtAdmin = User::factory()->districtAdmin($district)->create();

        $countQueries = function () use ($districtAdmin): int {
            DB::flushQueryLog();
            DB::enableQueryLog();
            $this->actingAs($districtAdmin->fresh())->getJson(route('api.district.overview'))->assertOk();
            DB::disableQueryLog();

            return count(DB::getQueryLog());
        };

        // Warm-up: the first request also loads the cached system settings.
        $countQueries();
        $withOne = $countQueries();
        Municipality::factory()->inDistrict($district)->count(4)->create()->each(
            fn (Municipality $municipality) => EnvironmentalConcern::factory()->inMunicipality($municipality)->withStatus(ConcernStatus::Resolved)->create(),
        );

        expect($countQueries())->toBe($withOne);
    });

    it('returns 403 to MENRO administrators', function () {
        $this->actingAs($this->admin)->getJson(route('api.district.overview'))->assertForbidden();
    });
});
