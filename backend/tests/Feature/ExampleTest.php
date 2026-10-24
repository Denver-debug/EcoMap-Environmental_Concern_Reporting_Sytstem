<?php

use App\Models\User;

test('the api root redirects to the frontend application', function () {
    $response = $this->get(route('home'));

    $response->assertRedirect(config('ecomap.frontend_url'));
});

test('the api health endpoint responds', function () {
    $this->getJson(route('api.health'))->assertOk()->assertJson(['status' => 'ok']);
});

test('api 404 responses do not reveal model names', function () {
    $user = User::factory()->create();

    $this->actingAs($user)->getJson('/api/reports/999999')
        ->assertNotFound()
        ->assertExactJson(['message' => 'Not found.']);
});

test('unauthenticated api requests receive a json 401 even without a json accept header', function () {
    $this->get('/api/menro/concerns', ['Accept' => 'text/html'])
        ->assertUnauthorized()
        ->assertJson(['message' => 'Unauthenticated.']);
});
