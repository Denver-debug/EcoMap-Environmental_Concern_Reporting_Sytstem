<?php

use App\Enums\ConcernPriority;
use App\Enums\ConcernStatus;
use App\Models\ConcernCategory;
use App\Models\EnvironmentalConcern;
use App\Models\Municipality;
use App\Models\User;
use App\Services\SystemSettings;

beforeEach(function () {
    ['municipality' => $this->municipality, 'office' => $this->office, 'barangay' => $this->barangay] = createTenant();
    ['municipality' => $this->foreignMunicipality] = createTenant();
    $this->resident = User::factory()->community($this->municipality)->create();
    $this->staff = User::factory()->menroAdmin($this->office)->create();
    $this->category = ConcernCategory::factory()->create(['name' => 'Illegal Dumping']);
});

/**
 * A report at a fixed point, so reports placed together share a grid cell.
 */
function reportAt(float $latitude, float $longitude, ConcernStatus $status, array $attributes = []): EnvironmentalConcern
{
    return EnvironmentalConcern::factory()
        ->inBarangay(test()->barangay)
        ->withStatus($status)
        ->create([
            'concern_category_id' => test()->category->id,
            'latitude' => $latitude,
            'longitude' => $longitude,
            ...$attributes,
        ]);
}

describe('staff grid', function () {
    it('scores open, resolved, and high-priority reports into levels', function () {
        reportAt(12.9701, 121.4801, ConcernStatus::Submitted, ['priority' => ConcernPriority::High]);
        reportAt(12.9701, 121.4801, ConcernStatus::Verified);
        reportAt(12.9701, 121.4801, ConcernStatus::InProgress);
        reportAt(12.9901, 121.4601, ConcernStatus::Resolved);

        $this->actingAs($this->staff)->getJson(route('api.menro.map.risk-grid'))
            ->assertOk()
            ->assertJsonCount(2, 'data.cells')
            // 3 × (1 report + 1 unresolved) + 0.5 high priority
            ->assertJsonPath('data.cells.0.score', 6.5)
            ->assertJsonPath('data.cells.0.level', 'high')
            ->assertJsonPath('data.cells.0.count', 3)
            ->assertJsonPath('data.cells.0.open', 3)
            ->assertJsonPath('data.cells.0.top_category', 'Illegal Dumping')
            ->assertJsonPath('data.cells.0.barangay', $this->barangay->name)
            ->assertJsonPath('data.cells.1.score', 1)
            ->assertJsonPath('data.cells.1.level', 'low')
            ->assertJsonPath('data.cells.1.open', 0)
            ->assertJsonPath('data.levels.3.key', 'severe')
            ->assertJsonPath('data.levels.3.min', 8);
    });

    it('reaches severe from four open reports in one cell', function () {
        foreach (range(1, 4) as $ignored) {
            reportAt(12.9701, 121.4801, ConcernStatus::Assigned);
        }

        $this->actingAs($this->staff)->getJson(route('api.menro.map.risk-grid'))
            ->assertOk()
            ->assertJsonPath('data.cells.0.score', 8)
            ->assertJsonPath('data.cells.0.level', 'severe');
    });

    it('leaves out rejected and duplicate reports', function () {
        reportAt(12.9701, 121.4801, ConcernStatus::Rejected);
        reportAt(12.9701, 121.4801, ConcernStatus::Duplicate);

        $this->actingAs($this->staff)->getJson(route('api.menro.map.risk-grid'))
            ->assertOk()
            ->assertJsonCount(0, 'data.cells');
    });

    it('refuses residents and municipalities outside the jurisdiction', function () {
        $this->actingAs($this->resident)->getJson(route('api.menro.map.risk-grid'))->assertForbidden();

        $this->actingAs($this->staff)
            ->getJson(route('api.menro.map.risk-grid', ['municipality_id' => $this->foreignMunicipality->id]))
            ->assertForbidden();
    });
});

describe('community grid', function () {
    it('counts only verified reports and never weighs priority', function () {
        reportAt(12.9701, 121.4801, ConcernStatus::Verified, ['priority' => ConcernPriority::High]);
        reportAt(12.9701, 121.4801, ConcernStatus::Submitted, ['reporter_id' => $this->resident->id]);
        reportAt(12.9701, 121.4801, ConcernStatus::Rejected);

        $response = $this->actingAs($this->resident)->getJson(route('api.map.risk-grid'))
            ->assertOk()
            ->assertJsonCount(1, 'data.cells')
            ->assertJsonPath('data.cells.0.count', 1)
            ->assertJsonPath('data.cells.0.score', 2)
            ->assertJsonPath('data.cells.0.level', 'moderate')
            ->assertJsonPath('data.weights.high_priority', 0);

        $verified = EnvironmentalConcern::query()->where('status', ConcernStatus::Verified)->sole();
        expect($response->getContent())
            ->not->toContain($verified->reference)
            ->not->toContain($verified->description);
    });

    it('filters cells by category', function () {
        $other = ConcernCategory::factory()->create();
        reportAt(12.9701, 121.4801, ConcernStatus::Verified);
        reportAt(12.9901, 121.4601, ConcernStatus::Verified, ['concern_category_id' => $other->id]);

        $this->actingAs($this->resident)->getJson(route('api.map.risk-grid', ['category_id' => $other->id]))
            ->assertOk()
            ->assertJsonCount(1, 'data.cells');
    });
});

describe('baseline', function () {
    it('fills the cells inside the municipality boundary', function () {
        $this->municipality->forceFill(['boundary_geojson' => json_encode(['type' => 'Polygon', 'coordinates' => [[
            [121.45, 12.95], [121.46, 12.95], [121.46, 12.96], [121.45, 12.96], [121.45, 12.95],
        ]]])])->save();

        $response = $this->actingAs($this->staff)->getJson(route('api.menro.map.risk-grid'))
            ->assertOk()
            ->assertJsonPath('meta.has_boundary', true)
            ->assertJsonPath('meta.baseline_skipped', false);

        $latStep = $response->json('data.lat_step');
        $lngStep = $response->json('data.lng_step');
        $spans = $response->json('data.baseline');

        expect($spans)->not->toBeEmpty();

        foreach ($spans as [$row, $first, $last]) {
            expect($row * $latStep)->toBeGreaterThanOrEqual(12.95)->toBeLessThanOrEqual(12.96)
                ->and($first * $lngStep)->toBeGreaterThanOrEqual(121.45)
                ->and($last * $lngStep)->toBeLessThanOrEqual(121.46)
                ->and($first)->toBeLessThanOrEqual($last);
        }
    });

    it('is empty without a boundary', function () {
        $this->actingAs($this->staff)->getJson(route('api.menro.map.risk-grid'))
            ->assertOk()
            ->assertJsonPath('data.baseline', [])
            ->assertJsonPath('meta.has_boundary', false);
    });
});

describe('public grid', function () {
    it('is available to guests with verified reports from the last year', function () {
        reportAt(12.9701, 121.4801, ConcernStatus::Verified);
        reportAt(12.9701, 121.4801, ConcernStatus::Submitted);
        reportAt(12.9701, 121.4801, ConcernStatus::Verified, ['submitted_at' => now()->subMonths(13)]);

        $response = $this->getJson(route('api.municipalities.risk-grid', $this->municipality->id))
            ->assertOk()
            ->assertJsonCount(1, 'data.cells')
            ->assertJsonPath('data.cells.0.count', 1)
            ->assertJsonPath('meta.municipality.name', $this->municipality->name)
            ->assertJsonPath('meta.period.months', 12);

        expect($response->headers->get('Cache-Control'))->toContain('public')->toContain('max-age=300');
    });

    it('returns 404 for a municipality that is not onboarded', function () {
        $inactive = Municipality::factory()->inactive()->create();

        $this->getJson(route('api.municipalities.risk-grid', $inactive->id))->assertNotFound();
    });

    it('returns 404 when an administrator turns it off', function () {
        app(SystemSettings::class)->update(['features.public_risk_map' => false], User::factory()->systemAdmin()->create());

        $this->getJson(route('api.municipalities.risk-grid', $this->municipality->id))->assertNotFound();
    });
});
