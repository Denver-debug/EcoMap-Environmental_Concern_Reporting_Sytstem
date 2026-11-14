<?php

use App\Enums\EcoEventStatus;
use App\Models\Barangay;
use App\Models\EcoEvent;
use App\Models\EcoEventRegistration;
use App\Models\User;
use App\Notifications\EcoEventAnnounced;
use App\Notifications\EcoEventCancelled;
use App\Notifications\EcoEventRescheduled;
use Illuminate\Support\Facades\Notification;

beforeEach(function () {
    ['municipality' => $this->municipality, 'office' => $this->office, 'barangay' => $this->barangay] = createTenant();
    ['municipality' => $this->foreignMunicipality, 'office' => $this->foreignOffice] = createTenant();
    $this->menroAdmin = User::factory()->menroAdmin($this->office)->create();
    $this->menroStaff = User::factory()->menroStaff($this->office)->create();
});

function eventPayload(array $overrides = []): array
{
    return [
        'title' => 'Malamig Shoreline Clean-up',
        'description' => 'Help clear plastic from the shoreline before the rainy season.',
        'type' => 'coastal_clean_up',
        'municipality_id' => test()->municipality->id,
        'barangay_id' => test()->barangay->id,
        'location_name' => 'Malamig shoreline, near the chapel',
        'latitude' => 12.97,
        'longitude' => 121.48,
        'starts_at' => now()->addDays(5)->toIso8601String(),
        'ends_at' => now()->addDays(5)->addHours(3)->toIso8601String(),
        'capacity' => 40,
        'points' => 30,
        'what_to_bring' => 'Gloves and a water bottle',
        ...$overrides,
    ];
}

/**
 * Registers residents through the API and returns them.
 *
 * @return list<User>
 */
function registerResidents(EcoEvent $event, int $count): array
{
    $residents = User::factory()->count($count)->community(test()->municipality)->create()->all();

    foreach ($residents as $resident) {
        test()->actingAs($resident)->postJson(route('api.events.register', $event))->assertCreated();
    }

    return $residents;
}

describe('create and edit', function () {
    it('lets a MENRO administrator create a draft for their municipality', function () {
        $this->actingAs($this->menroAdmin)->postJson(route('api.manage.events.store'), eventPayload())
            ->assertCreated()
            ->assertJsonPath('data.status.value', 'draft')
            ->assertJsonPath('data.barangay.id', $this->barangay->id)
            ->assertJsonPath('data.location', ['lat' => 12.97, 'lng' => 121.48])
            ->assertJsonPath('data.permissions.actions', ['publish', 'cancel']);

        expect(EcoEvent::query()->sole()->created_by_id)->toBe($this->menroAdmin->id);
    });

    it('returns 403 when a MENRO administrator creates for another municipality', function () {
        $this->actingAs($this->menroAdmin)
            ->postJson(route('api.manage.events.store'), eventPayload(['municipality_id' => $this->foreignMunicipality->id, 'barangay_id' => null]))
            ->assertForbidden();
    });

    it('returns 403 when MENRO staff try to create an event', function () {
        $this->actingAs($this->menroStaff)->postJson(route('api.manage.events.store'), eventPayload())->assertForbidden();
    });

    it('returns 403 for community members', function () {
        $resident = User::factory()->community($this->municipality)->create();

        $this->actingAs($resident)->getJson(route('api.manage.events.index'))->assertForbidden();
        $this->actingAs($resident)->postJson(route('api.manage.events.store'), eventPayload())->assertForbidden();
    });

    it('validates the schedule, place, and points', function () {
        $foreignBarangay = Barangay::factory()->create(['municipality_id' => $this->foreignMunicipality->id]);

        $this->actingAs($this->menroAdmin)->postJson(route('api.manage.events.store'), eventPayload([
            'barangay_id' => $foreignBarangay->id,
            'ends_at' => now()->addDays(4)->toIso8601String(),
            'latitude' => 12.97,
            'longitude' => null,
            'points' => 5000,
        ]))
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['barangay_id', 'ends_at', 'longitude', 'points']);
    });

    it('lets MENRO staff see their municipality\'s events but not edit them', function () {
        $own = EcoEvent::factory()->forMunicipality($this->municipality)->published()->create();
        $foreign = EcoEvent::factory()->forMunicipality($this->foreignMunicipality)->published()->create();

        $ids = collect($this->actingAs($this->menroStaff)->getJson(route('api.manage.events.index'))->assertOk()->json('data'))->pluck('id');
        expect($ids->all())->toBe([$own->id]);

        $this->actingAs($this->menroStaff)->getJson(route('api.manage.events.show', $own))
            ->assertOk()
            ->assertJsonPath('data.permissions.can_manage', false)
            ->assertJsonPath('data.permissions.can_check_in', true);
        $this->actingAs($this->menroStaff)->getJson(route('api.manage.events.show', $foreign))->assertForbidden();
        $this->actingAs($this->menroStaff)->putJson(route('api.manage.events.update', $own), eventPayload())->assertForbidden();
    });

    it('locks points once the event is published', function () {
        $event = EcoEvent::factory()->forMunicipality($this->municipality)->published()->create(['points' => 30]);

        $this->actingAs($this->menroAdmin)->putJson(route('api.manage.events.update', $event), eventPayload(['points' => 100]))
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['points']);
    });

    it('keeps capacity at or above the number registered', function () {
        $event = EcoEvent::factory()->forMunicipality($this->municipality)->published()->create();
        registerResidents($event, 3);

        $this->actingAs($this->menroAdmin)->putJson(route('api.manage.events.update', $event), eventPayload([
            'points' => $event->points,
            'capacity' => 2,
            'starts_at' => $event->starts_at->toIso8601String(),
            'ends_at' => $event->ends_at->toIso8601String(),
        ]))
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['capacity']);
    });

    it('tells registrants when the time changes and reminds them again', function () {
        $event = EcoEvent::factory()->forMunicipality($this->municipality)->published()->create(['reminded_at' => now()]);
        [$registrant] = registerResidents($event, 1);
        Notification::fake();

        $this->actingAs($this->menroAdmin)->putJson(route('api.manage.events.update', $event), eventPayload([
            'points' => $event->points,
            'starts_at' => now()->addDays(6)->toIso8601String(),
            'ends_at' => now()->addDays(6)->addHours(3)->toIso8601String(),
        ]))->assertOk();

        Notification::assertSentTo($registrant, EcoEventRescheduled::class);
        expect($event->refresh()->reminded_at)->toBeNull();
    });

    it('keeps finished events read-only', function () {
        $event = EcoEvent::factory()->forMunicipality($this->municipality)->finished()->create();

        $this->actingAs($this->menroAdmin)->putJson(route('api.manage.events.update', $event), eventPayload([
            'points' => $event->points,
            'starts_at' => $event->starts_at->toIso8601String(),
            'ends_at' => $event->ends_at->toIso8601String(),
        ]))
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['status']);
    });
});

describe('publish and cancel', function () {
    it('announces a published event to verified residents of the municipality only', function () {
        $event = EcoEvent::factory()->forMunicipality($this->municipality)->create();
        $resident = User::factory()->community($this->municipality)->create();
        $unverified = User::factory()->unverified()->community($this->municipality)->create();
        $foreign = User::factory()->community($this->foreignMunicipality)->create();
        Notification::fake();

        $this->actingAs($this->menroAdmin)->postJson(route('api.manage.events.transitions.store', $event), ['action' => 'publish'])
            ->assertOk()
            ->assertJsonPath('data.status.value', 'published')
            ->assertJsonPath('data.permissions.actions', ['cancel']);

        Notification::assertSentTo($resident, EcoEventAnnounced::class);
        Notification::assertNotSentTo([$unverified, $foreign, $this->menroAdmin], EcoEventAnnounced::class);
    });

    it('refuses to publish an event that has already ended', function () {
        $event = EcoEvent::factory()->forMunicipality($this->municipality)->create(['starts_at' => now()->subDays(2), 'ends_at' => now()->subDay()]);

        $this->actingAs($this->menroAdmin)->postJson(route('api.manage.events.transitions.store', $event), ['action' => 'publish'])
            ->assertUnprocessable();
    });

    it('requires a reason to cancel a published event and tells registrants', function () {
        $event = EcoEvent::factory()->forMunicipality($this->municipality)->published()->create();
        [$registrant] = registerResidents($event, 1);
        Notification::fake();

        $this->actingAs($this->menroAdmin)->postJson(route('api.manage.events.transitions.store', $event), ['action' => 'cancel'])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['reason']);

        $this->actingAs($this->menroAdmin)->postJson(route('api.manage.events.transitions.store', $event), ['action' => 'cancel', 'reason' => 'Storm signal no. 2'])
            ->assertOk()
            ->assertJsonPath('data.status.value', 'cancelled');

        Notification::assertSentTo($registrant, EcoEventCancelled::class, fn (EcoEventCancelled $notification) => str_contains($notification->toArray($registrant)['body'], 'Storm signal no. 2'));
    });

    it('refuses to cancel once residents have been checked in', function () {
        $event = EcoEvent::factory()->forMunicipality($this->municipality)->ongoing()->create();
        registerResidents($event, 1);
        EcoEventRegistration::query()->sole()->forceFill(['checked_in_at' => now()])->save();

        $this->actingAs($this->menroAdmin)->postJson(route('api.manage.events.transitions.store', $event), ['action' => 'cancel', 'reason' => 'Rain'])
            ->assertUnprocessable();

        expect($event->refresh()->status)->toBe(EcoEventStatus::Published);
    });

    it('returns 403 when MENRO staff try to publish', function () {
        $event = EcoEvent::factory()->forMunicipality($this->municipality)->create();

        $this->actingAs($this->menroStaff)->postJson(route('api.manage.events.transitions.store', $event), ['action' => 'publish'])
            ->assertForbidden();
    });
});
