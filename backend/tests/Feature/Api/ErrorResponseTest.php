<?php

use App\Models\Badge;
use App\Models\User;
use Illuminate\Support\Facades\Route;

/*
| The error bodies the SPA reads (frontend/src/lib/api.js): "message" for
| every status, plus "errors" keyed by field for 422. Both URL prefixes
| answer the same way, with APP_DEBUG off as in production.
*/

beforeEach(function () {
    config(['app.debug' => false]);
});

dataset('prefixes', ['/api', '/api/v1']);

it('answers 401 when signed out', function (string $prefix) {
    $this->getJson("{$prefix}/auth/me")
        ->assertUnauthorized()
        ->assertExactJson(['message' => 'Unauthenticated.']);
})->with('prefixes');

it('answers 403 with the policy message', function (string $prefix) {
    $this->actingAs(User::factory()->create())
        ->postJson("{$prefix}/admin/badges", [])
        ->assertForbidden()
        ->assertExactJson(['message' => 'This action is unauthorized.']);
})->with('prefixes');

it('answers 404 the same way for unknown URLs and missing records', function (string $prefix) {
    $admin = User::factory()->systemAdmin()->create();

    $this->getJson("{$prefix}/no-such-endpoint")->assertNotFound()->assertExactJson(['message' => 'Not found.']);
    $this->actingAs($admin)->getJson("{$prefix}/admin/users/999999")->assertNotFound()->assertExactJson(['message' => 'Not found.']);
    $this->actingAs($admin)->putJson("{$prefix}/admin/badges/999999", [])->assertNotFound()->assertExactJson(['message' => 'Not found.']);
})->with('prefixes');

it('answers 422 with every invalid field', function (string $prefix) {
    $admin = User::factory()->systemAdmin()->create();
    Badge::factory()->create(['name' => 'Taken']);

    $response = $this->actingAs($admin)->postJson("{$prefix}/admin/badges", ['name' => 'Taken', 'threshold' => 0]);

    $response->assertUnprocessable()
        ->assertJsonPath('message', 'The name has already been taken. (and 4 more errors)')
        ->assertJsonPath('errors.name', ['The name has already been taken.'])
        ->assertJsonPath('errors.threshold', ['The threshold field must be at least 1.']);

    expect(array_keys($response->json()))->toBe(['message', 'errors'])
        ->and(array_keys($response->json('errors')))->toEqualCanonicalizing(['name', 'description', 'criteria_type', 'threshold', 'is_active']);
})->with('prefixes');

it('leaves other statuses to Laravel, headers included', function (string $prefix) {
    $this->deleteJson("{$prefix}/auth/me")
        ->assertMethodNotAllowed()
        ->assertJsonStructure(['message']);

    $user = User::factory()->create(['email' => 'ana@example.com']);

    foreach (range(1, 5) as $attempt) {
        $this->postJson("{$prefix}/auth/login", ['email' => $user->email, 'password' => 'wrong-password']);
    }

    $this->postJson("{$prefix}/auth/login", ['email' => $user->email, 'password' => 'wrong-password'])
        ->assertTooManyRequests()
        ->assertHeader('Retry-After')
        ->assertJsonStructure(['message']);
})->with('prefixes');

it('hides internals of unexpected errors while debug is off', function () {
    Route::middleware('api')->get('/api/v1/__test-crash', fn () => throw new RuntimeException('database password is hunter2'));

    $this->getJson('/api/v1/__test-crash')
        ->assertServerError()
        ->assertExactJson(['message' => 'Server Error']);
});
