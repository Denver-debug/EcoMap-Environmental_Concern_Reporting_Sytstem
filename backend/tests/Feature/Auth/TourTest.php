<?php

use App\Models\User;

it('starts with no walkthrough completed', function () {
    $this->actingAs(User::factory()->create())
        ->getJson(route('api.auth.me'))
        ->assertJsonPath('data.completed_tours', []);
});

it('remembers each finished walkthrough once', function () {
    $user = User::factory()->create();

    $this->actingAs($user)->postJson(route('api.profile.tours.store'), ['tour' => 'community'])
        ->assertOk()
        ->assertJsonPath('data.completed_tours', ['community']);

    $this->actingAs($user)->postJson(route('api.profile.tours.store'), ['tour' => 'menro'])->assertOk();
    $this->actingAs($user)->postJson(route('api.profile.tours.store'), ['tour' => 'community'])
        ->assertOk()
        ->assertJsonPath('data.completed_tours', ['community', 'menro']);

    expect($user->fresh()->completed_tours)->toBe(['community', 'menro']);
});

it('rejects unknown walkthroughs and guests', function () {
    $this->postJson(route('api.profile.tours.store'), ['tour' => 'community'])->assertUnauthorized();

    $this->actingAs(User::factory()->create())
        ->postJson(route('api.profile.tours.store'), ['tour' => 'billing'])
        ->assertUnprocessable()
        ->assertJsonValidationErrors(['tour']);
});

it('cannot be set through the general profile update', function () {
    $user = User::factory()->create();

    $this->actingAs($user)->patchJson(route('api.profile.update'), ['name' => $user->name, 'email' => $user->email, 'completed_tours' => ['community']]);

    expect($user->fresh()->completed_tours)->toBeNull();
});
