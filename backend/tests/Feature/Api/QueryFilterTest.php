<?php

use App\Enums\ConcernStatus;
use App\Http\Filters\V1\ConcernFilter;
use App\Models\ConcernCategory;
use App\Models\EnvironmentalConcern;
use App\Models\User;
use Illuminate\Http\Request;

function concernFilter(array $query): ConcernFilter
{
    return new ConcernFilter(Request::create('/api/reports', 'GET', $query));
}

it('turns each filled parameter into its filter method', function () {
    $sql = EnvironmentalConcern::query()->filter(concernFilter(['category_id' => '4', 'assigned_to' => 'unassigned']))->toRawSql();

    expect($sql)->toContain('"concern_category_id" = 4')
        ->toContain('"assigned_to_id" is null');
});

it('ignores empty values, unknown parameters, and internal method names', function () {
    $plain = EnvironmentalConcern::query()->filter(concernFilter([]))->toRawSql();
    $noise = EnvironmentalConcern::query()->filter(concernFilter([
        'category_id' => '',
        'apply' => '1',
        'rules' => '1',
        'per_page' => '5',
        'without_sorting' => '1',
        'bbox' => '1,2,3,4',
        'municipality_id' => '9',
        'unknown' => 'x',
    ]))->toRawSql();

    expect($noise)->toBe($plain);
});

it('orders lists newest first by default and leaves map queries unordered', function () {
    $filters = concernFilter([]);

    expect(EnvironmentalConcern::query()->filter($filters)->getQuery()->orders)
        ->toBe([
            ['column' => 'submitted_at', 'direction' => 'desc'],
            ['column' => 'id', 'direction' => 'desc'],
        ])
        ->and(EnvironmentalConcern::query()->filter($filters->withoutSorting())->getQuery()->orders)->toBeNull();
});

it('filters the signed-in user\'s reports through the query string', function () {
    ['municipality' => $municipality] = createTenant();
    $reporter = User::factory()->community($municipality)->create();
    $litter = ConcernCategory::factory()->create();
    $water = ConcernCategory::factory()->create();

    $kept = EnvironmentalConcern::factory()->inMunicipality($municipality)->reportedBy($reporter)
        ->withStatus(ConcernStatus::Verified)->create(['concern_category_id' => $litter->id]);
    EnvironmentalConcern::factory()->inMunicipality($municipality)->reportedBy($reporter)
        ->withStatus(ConcernStatus::Submitted)->create(['concern_category_id' => $litter->id]);
    EnvironmentalConcern::factory()->inMunicipality($municipality)->reportedBy($reporter)
        ->withStatus(ConcernStatus::Verified)->create(['concern_category_id' => $water->id]);

    $this->actingAs($reporter)
        ->getJson(route('api.reports.index', ['status' => 'verified,not-a-status', 'category_id' => $litter->id]))
        ->assertOk()
        ->assertJsonCount(1, 'data')
        ->assertJsonPath('data.0.id', $kept->id);
});

it('still validates filter values before they reach the query', function () {
    ['municipality' => $municipality] = createTenant();

    $this->actingAs(User::factory()->community($municipality)->create())
        ->getJson(route('api.reports.index', ['category_id' => 'abc', 'priority' => 'urgent']))
        ->assertUnprocessable()
        ->assertJsonValidationErrors(['category_id', 'priority']);
});
