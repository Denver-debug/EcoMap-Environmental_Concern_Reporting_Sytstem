<?php

test('the api root redirects to the frontend application', function () {
    $response = $this->get(route('home'));

    $response->assertRedirect(config('ecomap.frontend_url'));
});

test('the api health endpoint responds', function () {
    $this->getJson(route('api.health'))->assertOk()->assertJson(['status' => 'ok']);
});
