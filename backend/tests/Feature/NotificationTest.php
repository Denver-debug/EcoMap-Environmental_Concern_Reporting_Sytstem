<?php

use App\Models\EnvironmentalConcern;
use App\Models\User;
use App\Notifications\ConcernStatusUpdated;

beforeEach(function () {
    $this->user = User::factory()->create();
    $this->concern = EnvironmentalConcern::factory()->reportedBy($this->user)->create();
    $this->user->notify(new ConcernStatusUpdated($this->concern));
    $this->user->notify(new ConcernStatusUpdated($this->concern));
});

it('lists the user\'s notifications with the unread count', function () {
    $this->actingAs($this->user)->getJson(route('api.notifications.index'))
        ->assertOk()
        ->assertJsonCount(2, 'data')
        ->assertJsonPath('data.0.kind', 'concern.status')
        ->assertJsonPath('data.0.link', '/app/reports/'.$this->concern->id)
        ->assertJsonPath('meta.unread', 2);
});

it('marks one notification as read', function () {
    $id = $this->user->notifications()->first()->id;

    $this->actingAs($this->user)->postJson(route('api.notifications.read', $id))->assertNoContent();

    $this->actingAs($this->user)->getJson(route('api.notifications.unread'))->assertJsonPath('data.unread', 1);
});

it('marks every notification as read', function () {
    $this->actingAs($this->user)->postJson(route('api.notifications.read-all'))->assertNoContent();

    expect($this->user->unreadNotifications()->count())->toBe(0);
});

it('returns 404 when marking another user\'s notification', function () {
    $id = $this->user->notifications()->first()->id;

    $this->actingAs(User::factory()->create())->postJson(route('api.notifications.read', $id))->assertNotFound();
});
