<?php

use App\Enums\RoleSlug;
use App\Http\Filters\V1\ConcernFilter;
use App\Http\Filters\V1\UserFilter;
use App\Models\ConcernCategory;
use App\Models\EnvironmentalConcern;
use App\Models\User;
use Illuminate\Http\Request;

/**
 * @return list<array{column: string, direction: string}>
 */
function concernOrder(array $query): array
{
    $filter = new ConcernFilter(Request::create('/api/reports', 'GET', $query));

    return EnvironmentalConcern::query()->filter($filter)->getQuery()->orders ?? [];
}

it('keeps the named sort presets the SPA sends', function (string $preset, array $expected) {
    expect(concernOrder(['sort' => $preset]))->toBe($expected);
})->with([
    'newest' => ['newest', [['column' => 'submitted_at', 'direction' => 'desc'], ['column' => 'id', 'direction' => 'desc']]],
    'oldest' => ['oldest', [['column' => 'submitted_at', 'direction' => 'asc'], ['column' => 'id', 'direction' => 'asc']]],
    'reference' => ['reference', [['column' => 'reference', 'direction' => 'asc'], ['column' => 'id', 'direction' => 'asc']]],
    'updated' => ['updated', [['column' => 'updated_at', 'direction' => 'desc'], ['column' => 'id', 'direction' => 'desc']]],
]);

it('accepts column names with a leading minus for descending order', function () {
    expect(concernOrder(['sort' => '-updatedAt,reference']))->toBe([
        ['column' => 'updated_at', 'direction' => 'desc'],
        ['column' => 'reference', 'direction' => 'asc'],
        ['column' => 'id', 'direction' => 'desc'],
    ]);
});

it('sorts newest first when no sort is given', function () {
    expect(concernOrder([]))->toBe(concernOrder(['sort' => 'newest']));
});

it('rejects sort names that are not on the allow-list with 422', function (string $sort) {
    ['municipality' => $municipality] = createTenant();

    $this->actingAs(User::factory()->community($municipality)->create())
        ->getJson(route('api.reports.index', ['sort' => $sort]))
        ->assertUnprocessable()
        ->assertJsonValidationErrors(['sort' => 'The selected sort is invalid.']);
})->with(['password', '-reporter_id', 'newest,reference', 'submitted_at', ',']);

it('orders the signed-in user\'s reports by the requested column', function () {
    ['municipality' => $municipality] = createTenant();
    $reporter = User::factory()->community($municipality)->create();
    $category = ConcernCategory::factory()->create();

    foreach (['ECO-B', 'ECO-C', 'ECO-A'] as $reference) {
        EnvironmentalConcern::factory()->inMunicipality($municipality)->reportedBy($reporter)
            ->create(['reference' => $reference, 'concern_category_id' => $category->id]);
    }

    $this->actingAs($reporter)->getJson(route('api.reports.index', ['sort' => '-reference']))
        ->assertOk()
        ->assertJsonPath('data.*.reference', ['ECO-C', 'ECO-B', 'ECO-A']);

    $this->actingAs($reporter)->getJson(route('v1.api.reports.index', ['sort' => 'reference']))
        ->assertOk()
        ->assertJsonPath('data.*.reference', ['ECO-A', 'ECO-B', 'ECO-C']);
});

it('orders the account list by name unless asked otherwise', function () {
    $filter = new UserFilter(Request::create('/api/admin/users'));
    $sorted = new UserFilter(Request::create('/api/admin/users', 'GET', ['sort' => '-createdAt,name']));

    expect(User::query()->filter($filter)->getQuery()->orders)->toBe([['column' => 'name', 'direction' => 'asc']])
        ->and(User::query()->filter($sorted)->getQuery()->orders)->toBe([
            ['column' => 'created_at', 'direction' => 'desc'],
            ['column' => 'name', 'direction' => 'asc'],
        ]);
});

it('sorts the account administration list through the query string', function () {
    $admin = User::factory()->create(['name' => 'Zed Admin']);
    $admin->assignRole(RoleSlug::SystemAdmin);
    User::factory()->create(['name' => 'Ana Cruz']);

    $this->actingAs($admin)->getJson(route('api.admin.users.index', ['sort' => '-name']))
        ->assertOk()
        ->assertJsonPath('data.0.name', 'Zed Admin');

    $this->actingAs($admin)->getJson(route('api.admin.users.index', ['sort' => 'password']))
        ->assertUnprocessable()
        ->assertJsonValidationErrors(['sort']);
});
