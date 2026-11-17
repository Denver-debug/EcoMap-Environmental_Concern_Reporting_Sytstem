<?php

use App\Enums\EcoEventStatus;
use App\Models\EcoEvent;
use App\Models\EcoEventRegistration;
use App\Models\User;
use App\Services\SystemSettings;

beforeEach(function () {
    ['municipality' => $this->municipality, 'barangay' => $this->barangay] = createTenant();
    ['municipality' => $this->foreignMunicipality] = createTenant();
    $this->resident = User::factory()->community($this->municipality, $this->barangay)->create();
});

describe('browsing', function () {
    it('lists upcoming published events in the resident\'s municipality, soonest first', function () {
        $later = EcoEvent::factory()->forMunicipality($this->municipality)->published()->create(['starts_at' => now()->addDays(9), 'ends_at' => now()->addDays(9)->addHours(2)]);
        $soon = EcoEvent::factory()->forMunicipality($this->municipality)->published()->create(['starts_at' => now()->addDay(), 'ends_at' => now()->addDay()->addHours(2)]);
        $ongoing = EcoEvent::factory()->forMunicipality($this->municipality)->ongoing()->create();
        EcoEvent::factory()->forMunicipality($this->municipality)->create();
        EcoEvent::factory()->forMunicipality($this->municipality)->finished()->create();
        EcoEvent::factory()->forMunicipality($this->foreignMunicipality)->published()->create();

        $ids = collect($this->actingAs($this->resident)->getJson(route('api.events.index'))->assertOk()->json('data'))->pluck('id');

        expect($ids->all())->toBe([$ongoing->id, $soon->id, $later->id]);
    });

    it('lists past events and the resident\'s own registrations', function () {
        $past = EcoEvent::factory()->forMunicipality($this->municipality)->finished()->create();
        $joined = EcoEvent::factory()->forMunicipality($this->municipality)->published()->create();
        EcoEvent::factory()->forMunicipality($this->municipality)->published()->create();
        $this->actingAs($this->resident)->postJson(route('api.events.register', $joined))->assertCreated();

        $this->actingAs($this->resident)->getJson(route('api.events.index', ['filter' => 'past']))
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.id', $past->id)
            ->assertJsonPath('data.0.phase', 'ended');

        $this->actingAs($this->resident)->getJson(route('api.events.index', ['filter' => 'mine']))
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.id', $joined->id)
            ->assertJsonPath('data.0.my_registration.checked_in_at', null);
    });

    it('returns 404 for drafts and for events in another municipality', function () {
        $draft = EcoEvent::factory()->forMunicipality($this->municipality)->create();
        $foreign = EcoEvent::factory()->forMunicipality($this->foreignMunicipality)->published()->create();

        $this->actingAs($this->resident)->getJson(route('api.events.show', $draft))->assertNotFound();
        $this->actingAs($this->resident)->getJson(route('api.events.show', $foreign))->assertNotFound();
        $this->actingAs($this->resident)->postJson(route('api.events.register', $foreign))->assertNotFound();
    });

    it('shows a cancelled event the resident registered for, with the reason', function () {
        $event = EcoEvent::factory()->forMunicipality($this->municipality)->published()->create();
        $this->actingAs($this->resident)->postJson(route('api.events.register', $event))->assertCreated();
        $event->forceFill(['status' => EcoEventStatus::Cancelled, 'cancellation_reason' => 'Storm warning'])->save();

        $this->actingAs($this->resident)->getJson(route('api.events.show', $event))
            ->assertOk()
            ->assertJsonPath('data.status.value', 'cancelled')
            ->assertJsonPath('data.cancellation_reason', 'Storm warning')
            ->assertJsonPath('data.registration_open', false);
    });

    it('counts neighbours from the resident\'s barangay who are going', function () {
        $event = EcoEvent::factory()->forMunicipality($this->municipality)->published()->create();

        foreach (User::factory()->count(2)->community($this->municipality, $this->barangay)->create() as $neighbor) {
            $this->actingAs($neighbor)->postJson(route('api.events.register', $event))->assertCreated();
        }

        $this->actingAs(User::factory()->community($this->municipality)->create())->postJson(route('api.events.register', $event))->assertCreated();

        $this->actingAs($this->resident)->getJson(route('api.events.show', $event))
            ->assertOk()
            ->assertJsonPath('data.registrations_count', 3)
            ->assertJsonPath('data.neighbors_going', 2);
    });

    it('is hidden from residents when the feature is switched off', function () {
        $event = EcoEvent::factory()->forMunicipality($this->municipality)->published()->create();
        app(SystemSettings::class)->update(['features.events' => false], User::factory()->systemAdmin()->create());

        $this->actingAs($this->resident)->getJson(route('api.events.index'))->assertNotFound();
        $this->actingAs($this->resident)->getJson(route('api.events.show', $event))->assertNotFound();
    });
});

describe('registration', function () {
    it('gives the resident one ticket however often they register', function () {
        $event = EcoEvent::factory()->forMunicipality($this->municipality)->published()->create();

        $code = $this->actingAs($this->resident)->postJson(route('api.events.register', $event))
            ->assertCreated()
            ->json('data.ticket_code');

        $this->actingAs($this->resident)->postJson(route('api.events.register', $event))
            ->assertOk()
            ->assertJsonPath('data.ticket_code', $code);

        expect($code)->toMatch('/^[A-HJ-NP-Z2-9]{8}$/')
            ->and(EcoEventRegistration::query()->sole()->barangay_id)->toBe($this->barangay->id);

        $this->actingAs($this->resident)->getJson(route('api.events.show', $event))
            ->assertOk()
            ->assertJsonPath('data.my_registration.ticket_code', $code);
    });

    it('never shows one resident another resident\'s ticket', function () {
        $event = EcoEvent::factory()->forMunicipality($this->municipality)->published()->create();
        $this->actingAs($this->resident)->postJson(route('api.events.register', $event))->assertCreated();

        $this->actingAs(User::factory()->community($this->municipality)->create())->getJson(route('api.events.show', $event))
            ->assertOk()
            ->assertJsonPath('data.my_registration', null);
    });

    it('refuses registration when the event is full', function () {
        $event = EcoEvent::factory()->forMunicipality($this->municipality)->published()->create(['capacity' => 1]);
        $this->actingAs(User::factory()->community($this->municipality)->create())->postJson(route('api.events.register', $event))->assertCreated();

        $this->actingAs($this->resident)->getJson(route('api.events.show', $event))
            ->assertJsonPath('data.spots_left', 0)
            ->assertJsonPath('data.registration_open', false);

        $this->actingAs($this->resident)->postJson(route('api.events.register', $event))
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['event']);
    });

    it('accepts walk-in registrations during the event but not after it', function () {
        $ongoing = EcoEvent::factory()->forMunicipality($this->municipality)->ongoing()->create();
        $finished = EcoEvent::factory()->forMunicipality($this->municipality)->finished()->create();

        $this->actingAs($this->resident)->postJson(route('api.events.register', $ongoing))->assertCreated();
        $this->actingAs($this->resident)->postJson(route('api.events.register', $finished))->assertUnprocessable();
    });

    it('requires a verified email to register', function () {
        $event = EcoEvent::factory()->forMunicipality($this->municipality)->published()->create();
        $unverified = User::factory()->unverified()->community($this->municipality)->create();

        $this->actingAs($unverified)->postJson(route('api.events.register', $event))->assertForbidden();
    });

    it('lets a resident cancel only before check-in', function () {
        $event = EcoEvent::factory()->forMunicipality($this->municipality)->published()->create();
        $this->actingAs($this->resident)->postJson(route('api.events.register', $event))->assertCreated();

        $this->actingAs($this->resident)->deleteJson(route('api.events.withdraw', $event))->assertNoContent();
        expect(EcoEventRegistration::query()->count())->toBe(0);

        $this->actingAs($this->resident)->postJson(route('api.events.register', $event))->assertCreated();
        EcoEventRegistration::query()->sole()->forceFill(['checked_in_at' => now()])->save();

        $this->actingAs($this->resident)->deleteJson(route('api.events.withdraw', $event))->assertUnprocessable();
    });

    it('ignores client-supplied attendance when registering', function () {
        $event = EcoEvent::factory()->forMunicipality($this->municipality)->published()->create();

        $this->actingAs($this->resident)->postJson(route('api.events.register', $event), ['checked_in_at' => now(), 'ticket_code' => 'AAAAAAAA'])
            ->assertCreated();

        $registration = EcoEventRegistration::query()->sole();
        expect($registration->checked_in_at)->toBeNull()
            ->and($registration->ticket_code)->not->toBe('AAAAAAAA');
    });
});
