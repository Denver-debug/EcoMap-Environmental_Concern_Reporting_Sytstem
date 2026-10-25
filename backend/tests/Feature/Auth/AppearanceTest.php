<?php

use App\Enums\Appearance;
use App\Models\User;
use App\Services\SystemSettings;

it('follows the platform default until someone chooses', function () {
    $user = User::factory()->create();

    $this->actingAs($user)->getJson(route('api.auth.me'))->assertJsonPath('data.appearance', null);
});

it('saves a light, dark, or system preference and can return to the default', function () {
    $user = User::factory()->create();

    $this->actingAs($user)->patchJson(route('api.profile.appearance'), ['appearance' => 'dark'])
        ->assertOk()
        ->assertJsonPath('data.appearance', 'dark');
    expect($user->fresh()->appearance)->toBe(Appearance::Dark);

    $this->actingAs($user)->patchJson(route('api.profile.appearance'), ['appearance' => null])
        ->assertOk()
        ->assertJsonPath('data.appearance', null);
});

it('keeps a personal choice when the platform default changes', function () {
    $user = User::factory()->create(['appearance' => Appearance::Light]);

    app(SystemSettings::class)->update(['appearance.default_mode' => 'dark'], User::factory()->systemAdmin()->create());

    $this->actingAs($user)->getJson(route('api.auth.me'))->assertJsonPath('data.appearance', 'light');
    $this->getJson(route('api.settings.public'))->assertJsonPath('data.appearance.default_mode', 'dark');
});

it('rejects unknown modes and guests', function () {
    $this->patchJson(route('api.profile.appearance'), ['appearance' => 'dark'])->assertUnauthorized();

    $this->actingAs(User::factory()->create())
        ->patchJson(route('api.profile.appearance'), ['appearance' => 'sepia'])
        ->assertUnprocessable()
        ->assertJsonValidationErrors(['appearance']);
});

it('cannot be set through the general profile update', function () {
    $user = User::factory()->create();

    $this->actingAs($user)->patchJson(route('api.profile.update'), ['name' => $user->name, 'email' => $user->email, 'appearance' => 'dark']);

    expect($user->fresh()->appearance)->toBeNull();
});
