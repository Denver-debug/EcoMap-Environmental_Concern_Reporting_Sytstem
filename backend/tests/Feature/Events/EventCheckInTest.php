<?php

use App\Enums\PointTransactionType;
use App\Models\EcoEvent;
use App\Models\EcoEventRegistration;
use App\Models\EcoPointTransaction;
use App\Models\User;
use App\Notifications\EcoEventAttended;
use App\Notifications\EcoEventReminder;
use App\Services\PointLedger;
use Database\Seeders\BadgeSeeder;
use Illuminate\Support\Facades\Notification;

beforeEach(function () {
    ['municipality' => $this->municipality, 'office' => $this->office, 'barangay' => $this->barangay] = createTenant();
    ['office' => $this->foreignOffice] = createTenant();
    $this->menroStaff = User::factory()->menroStaff($this->office)->create();
    $this->resident = User::factory()->community($this->municipality, $this->barangay)->create();
    $this->event = EcoEvent::factory()->forMunicipality($this->municipality)->ongoing()->create(['points' => 30]);
});

/**
 * The resident's ticket code for the event.
 */
function ticketFor(User $resident, EcoEvent $event): string
{
    return test()->actingAs($resident)->postJson(route('api.events.register', $event))->json('data.ticket_code');
}

it('checks a resident in by ticket and credits the event points once', function () {
    $this->seed(BadgeSeeder::class);
    $ticket = ticketFor($this->resident, $this->event);
    Notification::fake();

    $this->actingAs($this->menroStaff)->postJson(route('api.manage.events.check-ins.store', $this->event), ['ticket' => $ticket])
        ->assertOk()
        ->assertJsonPath('data.already_checked_in', false)
        ->assertJsonPath('data.points_awarded', 30)
        ->assertJsonPath('data.registration.user.name', $this->resident->name)
        ->assertJsonPath('data.registration.check_in_method', 'ticket');

    $this->actingAs($this->menroStaff)->postJson(route('api.manage.events.check-ins.store', $this->event), ['ticket' => $ticket])
        ->assertOk()
        ->assertJsonPath('data.already_checked_in', true)
        ->assertJsonPath('data.points_awarded', 0);

    $transaction = EcoPointTransaction::query()->sole();
    expect($transaction->type)->toBe(PointTransactionType::EventAttendance)
        ->and($transaction->eco_event_id)->toBe($this->event->id)
        ->and(app(PointLedger::class)->balance($this->resident))->toBe(30)
        ->and($this->resident->badges()->pluck('slug')->all())->toContain('bayanihan-volunteer');

    Notification::assertSentToTimes($this->resident, EcoEventAttended::class, 1);

    $this->actingAs($this->resident)->getJson(route('api.events.show', $this->event))
        ->assertJsonPath('data.attended_count', 1)
        ->assertJsonPath('data.my_registration.checked_in_at', fn ($value) => $value !== null);
});

it('reads tickets however they were scanned or typed', function () {
    $ticket = ticketFor($this->resident, $this->event);
    $typed = strtolower(substr($ticket, 0, 4).'-'.substr($ticket, 4));

    $this->actingAs($this->menroStaff)->postJson(route('api.manage.events.check-ins.store', $this->event), ['ticket' => 'ecomap:ticket:'.$typed])
        ->assertOk()
        ->assertJsonPath('data.already_checked_in', false);
});

it('checks a resident in from the attendance list', function () {
    ticketFor($this->resident, $this->event);
    $registration = EcoEventRegistration::query()->sole();

    $this->actingAs($this->menroStaff)->postJson(route('api.manage.events.check-ins.store', $this->event), ['registration_id' => $registration->id])
        ->assertOk()
        ->assertJsonPath('data.registration.check_in_method', 'roster')
        ->assertJsonPath('data.registration.checked_in_by', $this->menroStaff->name);
});

it('rejects unknown tickets and tickets for another event', function () {
    $other = EcoEvent::factory()->forMunicipality($this->municipality)->ongoing()->create();
    $ticket = ticketFor($this->resident, $other);

    $this->actingAs($this->menroStaff)->postJson(route('api.manage.events.check-ins.store', $this->event), ['ticket' => 'ZZZZZZZZ'])
        ->assertUnprocessable()
        ->assertJsonValidationErrors(['ticket']);

    $this->actingAs($this->menroStaff)->postJson(route('api.manage.events.check-ins.store', $this->event), ['ticket' => $ticket])
        ->assertUnprocessable()
        ->assertJsonPath('errors.ticket.0', 'This ticket is for a different event.');

    expect(EcoPointTransaction::query()->count())->toBe(0);
});

it('takes check-ins only inside the check-in window', function () {
    $upcoming = EcoEvent::factory()->forMunicipality($this->municipality)->published()->create(['starts_at' => now()->addHours(3), 'ends_at' => now()->addHours(6)]);
    $finished = EcoEvent::factory()->forMunicipality($this->municipality)->published()->create(['starts_at' => now()->subHours(6), 'ends_at' => now()->subHours(3)]);
    $early = ticketFor($this->resident, $upcoming);
    $late = EcoEventRegistration::query()->create([
        'eco_event_id' => $finished->id,
        'user_id' => $this->resident->id,
        'ticket_code' => EcoEventRegistration::newTicketCode(),
        'registered_at' => now()->subDay(),
    ]);

    $this->actingAs($this->menroStaff)->postJson(route('api.manage.events.check-ins.store', $upcoming), ['ticket' => $early])
        ->assertUnprocessable()
        ->assertJsonPath('errors.ticket.0', 'Check-in opens 60 minutes before the event starts.');

    $this->actingAs($this->menroStaff)->postJson(route('api.manage.events.check-ins.store', $finished), ['ticket' => $late->ticket_code])
        ->assertUnprocessable()
        ->assertJsonPath('errors.ticket.0', 'Check-in for this event has closed.');
});

it('does not let staff check themselves in', function () {
    $this->menroStaff->forceFill(['municipality_id' => $this->municipality->id])->save();
    $ticket = ticketFor($this->menroStaff, $this->event);

    $this->actingAs($this->menroStaff)->postJson(route('api.manage.events.check-ins.store', $this->event), ['ticket' => $ticket])
        ->assertUnprocessable();
});

it('returns 403 for staff of another municipality and for residents', function () {
    $ticket = ticketFor($this->resident, $this->event);
    $foreignStaff = User::factory()->menroStaff($this->foreignOffice)->create();

    $this->actingAs($foreignStaff)->postJson(route('api.manage.events.check-ins.store', $this->event), ['ticket' => $ticket])->assertForbidden();
    $this->actingAs($this->resident)->postJson(route('api.manage.events.check-ins.store', $this->event), ['ticket' => $ticket])->assertForbidden();
    $this->actingAs($this->resident)->getJson(route('api.manage.events.registrations', $this->event))->assertForbidden();
});

it('records attendance and badges for events worth no points', function () {
    $this->seed(BadgeSeeder::class);
    $event = EcoEvent::factory()->forMunicipality($this->municipality)->ongoing()->create(['points' => 0]);
    $ticket = ticketFor($this->resident, $event);

    $this->actingAs($this->menroStaff)->postJson(route('api.manage.events.check-ins.store', $event), ['ticket' => $ticket])
        ->assertOk()
        ->assertJsonPath('data.points_awarded', 0);

    expect(EcoPointTransaction::query()->count())->toBe(0)
        ->and($this->resident->badges()->pluck('slug')->all())->toContain('bayanihan-volunteer');
});

it('lists registrations with attended residents first', function () {
    $ticket = ticketFor($this->resident, $this->event);
    $other = User::factory()->community($this->municipality)->create(['name' => 'Ana Reyes']);
    ticketFor($other, $this->event);
    $this->actingAs($this->menroStaff)->postJson(route('api.manage.events.check-ins.store', $this->event), ['ticket' => $ticket])->assertOk();

    $this->actingAs($this->menroStaff)->getJson(route('api.manage.events.registrations', $this->event))
        ->assertOk()
        ->assertJsonCount(2, 'data')
        ->assertJsonPath('data.0.user.id', $this->resident->id)
        ->assertJsonPath('data.1.checked_in_at', null);

    $this->actingAs($this->menroStaff)->getJson(route('api.manage.events.registrations', ['event' => $this->event, 'attended' => 'no', 'search' => 'Reyes']))
        ->assertOk()
        ->assertJsonCount(1, 'data')
        ->assertJsonPath('data.0.user.name', 'Ana Reyes');
});

it('reminds registrants once before the event starts', function () {
    $event = EcoEvent::factory()->forMunicipality($this->municipality)->published()->create(['starts_at' => now()->addHours(20), 'ends_at' => now()->addHours(23)]);
    $later = EcoEvent::factory()->forMunicipality($this->municipality)->published()->create(['starts_at' => now()->addDays(4), 'ends_at' => now()->addDays(4)->addHours(3)]);
    ticketFor($this->resident, $event);
    ticketFor($this->resident, $later);
    Notification::fake();

    $this->artisan('ecomap:send-event-reminders')->assertSuccessful();
    $this->artisan('ecomap:send-event-reminders')->assertSuccessful();

    Notification::assertSentToTimes($this->resident, EcoEventReminder::class, 1);
    expect($event->refresh()->reminded_at)->not->toBeNull()
        ->and($later->refresh()->reminded_at)->toBeNull();
});
