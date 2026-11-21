<?php

namespace App\Services;

use App\Enums\EcoEventStatus;
use App\Enums\PointTransactionType;
use App\Enums\UserStatus;
use App\Models\EcoEvent;
use App\Models\EcoEventRegistration;
use App\Models\User;
use App\Notifications\EcoEventAnnounced;
use App\Notifications\EcoEventAttended;
use App\Notifications\EcoEventCancelled;
use App\Notifications\EcoEventReminder;
use App\Notifications\EcoEventRescheduled;
use App\Services\Challenges\ChallengeProgressService;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Illuminate\Validation\ValidationException;

/**
 * Eco events from planning to attendance. Points are credited only when
 * MENRO staff check a resident in during the check-in window, once per
 * resident per event (the ledger key is derived from both).
 */
class EcoEventService
{
    /**
     * @var list<string>
     */
    public const ACTIONS = ['publish', 'cancel'];

    /**
     * Changing these on a published event tells registrants.
     *
     * @var list<string>
     */
    private const SCHEDULE_FIELDS = ['starts_at', 'ends_at', 'location_name'];

    public function __construct(
        private readonly PointLedger $ledger,
        private readonly BadgeEvaluator $badges,
        private readonly ActivityLogger $activity,
        private readonly ChallengeProgressService $progress,
    ) {}

    /**
     * @param  array<string, mixed>  $attributes
     */
    public function create(array $attributes, User $actor, bool $isDemo = false): EcoEvent
    {
        $event = new EcoEvent($attributes);
        $event->forceFill([
            'status' => EcoEventStatus::Draft,
            'created_by_id' => $actor->id,
            'updated_by_id' => $actor->id,
            'is_demo' => $isDemo,
        ])->save();

        $this->activity->log('event.created', $event, ['title' => $event->title], $actor);

        return $event;
    }

    /**
     * @param  array<string, mixed>  $attributes
     */
    public function update(EcoEvent $event, array $attributes, User $actor): EcoEvent
    {
        return DB::transaction(function () use ($event, $attributes, $actor) {
            $event = EcoEvent::query()->lockForUpdate()->findOrFail($event->id);

            if ($event->status === EcoEventStatus::Cancelled || ($event->status === EcoEventStatus::Published && $event->hasEnded())) {
                throw ValidationException::withMessages(['status' => 'Cancelled and finished events are read-only so attendance records stay explainable.']);
            }

            $event->fill($attributes);

            if ($event->status === EcoEventStatus::Published) {
                if ($event->isDirty('municipality_id')) {
                    throw ValidationException::withMessages(['municipality_id' => 'A published event cannot move to another municipality.']);
                }

                // Residents registered for the points that were announced.
                if ($event->isDirty('points')) {
                    throw ValidationException::withMessages(['points' => 'EcoPoints are locked once an event is published.']);
                }
            }

            $registered = $event->registrations()->count();

            if ($event->capacity !== null && $event->capacity < $registered) {
                throw ValidationException::withMessages(['capacity' => sprintf('%d residents are already registered. Capacity cannot go below that.', $registered)]);
            }

            $dirty = array_keys($event->getDirty());

            if ($dirty === []) {
                return $event;
            }

            $rescheduled = $event->status === EcoEventStatus::Published && array_intersect($dirty, self::SCHEDULE_FIELDS) !== [];

            $event->forceFill([
                'updated_by_id' => $actor->id,
                // A new start time gets a new reminder.
                'reminded_at' => $event->isDirty('starts_at') ? null : $event->reminded_at,
            ])->save();

            $this->activity->log('event.updated', $event, ['fields' => $dirty], $actor);

            if ($rescheduled) {
                Notification::send($this->registrants($event), new EcoEventRescheduled($event));
            }

            return $event;
        });
    }

    /**
     * publish or cancel. Publishing tells every resident of the municipality.
     */
    public function apply(EcoEvent $event, string $action, User $actor, ?string $reason = null): EcoEvent
    {
        return match ($action) {
            'publish' => $this->publish($event, $actor),
            'cancel' => $this->cancel($event, $actor, $reason),
            default => throw ValidationException::withMessages(['action' => 'Unknown event action.']),
        };
    }

    public function register(EcoEvent $event, User $user): EcoEventRegistration
    {
        return DB::transaction(function () use ($event, $user) {
            // The lock serializes registrations so capacity cannot be exceeded.
            $event = EcoEvent::query()->lockForUpdate()->findOrFail($event->id);

            $existing = $event->registrations()->where('user_id', $user->id)->first();

            if ($existing !== null) {
                return $existing;
            }

            if (! $event->acceptsRegistrations()) {
                throw ValidationException::withMessages(['event' => 'Registration is closed for this event.']);
            }

            if ($event->capacity !== null && $event->registrations()->count() >= $event->capacity) {
                throw ValidationException::withMessages(['event' => 'This event is full.']);
            }

            try {
                return DB::transaction(fn () => EcoEventRegistration::query()->create([
                    'eco_event_id' => $event->id,
                    'user_id' => $user->id,
                    'barangay_id' => $user->barangay_id,
                    'ticket_code' => EcoEventRegistration::newTicketCode(),
                    'registered_at' => now(),
                ]));
            } catch (UniqueConstraintViolationException) {
                return $event->registrations()->where('user_id', $user->id)->firstOrFail();
            }
        });
    }

    public function withdraw(EcoEvent $event, User $user): void
    {
        $registration = $event->registrations()->where('user_id', $user->id)->firstOrFail();

        if ($registration->checked_in_at !== null || $event->hasEnded()) {
            throw ValidationException::withMessages(['event' => 'You can cancel your registration only before you are checked in and before the event ends.']);
        }

        $registration->delete();
    }

    /**
     * Record attendance and credit the event's points. Checking in someone
     * already checked in changes nothing.
     *
     * @param  'ticket'|'roster'  $method
     * @return array{registration: EcoEventRegistration, already_checked_in: bool, points_awarded: int}
     */
    public function checkIn(EcoEvent $event, EcoEventRegistration $registration, User $staff, string $method): array
    {
        return DB::transaction(function () use ($event, $registration, $staff, $method) {
            $registration = EcoEventRegistration::query()->lockForUpdate()->with('user')->findOrFail($registration->id);

            if ($registration->eco_event_id !== $event->id) {
                throw ValidationException::withMessages(['ticket' => 'This ticket is for a different event.']);
            }

            if ($registration->checked_in_at !== null) {
                return ['registration' => $registration, 'already_checked_in' => true, 'points_awarded' => 0];
            }

            if (! $event->checkInOpen()) {
                throw ValidationException::withMessages(['ticket' => $this->checkInClosedMessage($event)]);
            }

            if ($registration->user_id === $staff->id) {
                throw ValidationException::withMessages(['ticket' => 'Ask another MENRO staff member to check you in.']);
            }

            $attendee = $registration->user;

            if (! $attendee->isActive()) {
                throw ValidationException::withMessages(['ticket' => 'This account is suspended, so attendance cannot be recorded.']);
            }

            $registration->forceFill([
                'checked_in_at' => now(),
                'checked_in_by_id' => $staff->id,
                'check_in_method' => $method,
            ])->save();

            $transaction = $this->ledger->award(
                user: $attendee,
                points: $event->points,
                type: PointTransactionType::EventAttendance,
                reason: 'Attended · '.$event->title,
                idempotencyKey: sprintf('event:%d:user:%d', $event->id, $attendee->id),
                municipalityId: $event->municipality_id,
                ecoEventId: $event->id,
            );

            // The ledger already re-checked badges when it paid points.
            if ($transaction === null) {
                $this->badges->evaluate($attendee);
            }

            $this->progress->recordEventAttendance($event, $registration, $attendee, $registration->checked_in_at ?? now());

            $points = $transaction->points ?? 0;
            $attendee->notify(new EcoEventAttended($event, $points));
            $this->activity->log('event.checked_in', $event, ['user_id' => $attendee->id, 'method' => $method, 'points' => $points], $staff);

            return ['registration' => $registration, 'already_checked_in' => false, 'points_awarded' => $points];
        });
    }

    /**
     * Remind registrants of events starting within the reminder window.
     * Called by the scheduler; each event is reminded once per start time.
     *
     * @return int number of events reminded
     */
    public function sendDueReminders(?CarbonInterface $now = null): int
    {
        $now ??= CarbonImmutable::now();
        $hours = (int) config('ecomap.events.reminder_hours', 24);

        $due = EcoEvent::query()
            ->where('status', EcoEventStatus::Published)
            ->whereNull('reminded_at')
            ->where('starts_at', '>', $now)
            ->where('starts_at', '<=', $now->addHours($hours))
            ->pluck('id');

        $reminded = 0;

        foreach ($due as $id) {
            $reminded += DB::transaction(function () use ($id, $now) {
                $event = EcoEvent::query()->lockForUpdate()->whereKey($id)->whereNull('reminded_at')->first();

                if ($event === null) {
                    return 0;
                }

                $event->forceFill(['reminded_at' => $now])->save();
                Notification::send($this->registrants($event), new EcoEventReminder($event));

                return 1;
            });
        }

        return $reminded;
    }

    private function publish(EcoEvent $event, User $actor): EcoEvent
    {
        $event = DB::transaction(function () use ($event, $actor) {
            $event = EcoEvent::query()->lockForUpdate()->findOrFail($event->id);

            if ($event->status !== EcoEventStatus::Draft) {
                throw ValidationException::withMessages(['action' => 'Only a draft can be published.']);
            }

            if ($event->hasEnded()) {
                throw ValidationException::withMessages(['action' => 'This event has already ended. Update the schedule before publishing.']);
            }

            $event->forceFill([
                'status' => EcoEventStatus::Published,
                'published_at' => now(),
                'updated_by_id' => $actor->id,
            ])->save();

            $this->activity->log('event.published', $event, ['title' => $event->title], $actor);

            return $event;
        });

        $this->announce($event, $actor);

        return $event;
    }

    private function cancel(EcoEvent $event, User $actor, ?string $reason): EcoEvent
    {
        return DB::transaction(function () use ($event, $actor, $reason) {
            $event = EcoEvent::query()->lockForUpdate()->findOrFail($event->id);
            $wasPublished = $event->status === EcoEventStatus::Published;

            if ($event->status === EcoEventStatus::Cancelled) {
                throw ValidationException::withMessages(['action' => 'This event is already cancelled.']);
            }

            if ($wasPublished && $event->hasEnded()) {
                throw ValidationException::withMessages(['action' => 'A finished event cannot be cancelled.']);
            }

            if ($event->registrations()->whereNotNull('checked_in_at')->exists()) {
                throw ValidationException::withMessages(['action' => 'Residents have already been checked in and credited, so this event cannot be cancelled.']);
            }

            if ($wasPublished && blank($reason)) {
                throw ValidationException::withMessages(['reason' => 'Tell registrants why the event is cancelled.']);
            }

            $event->forceFill([
                'status' => EcoEventStatus::Cancelled,
                'cancelled_at' => now(),
                'cancellation_reason' => $reason,
                'updated_by_id' => $actor->id,
            ])->save();

            $this->activity->log('event.cancelled', $event, ['reason' => $reason], $actor);

            if ($wasPublished) {
                Notification::send($this->registrants($event), new EcoEventCancelled($event));
            }

            return $event;
        });
    }

    /**
     * Notify active, verified residents of the event's municipality, in chunks.
     */
    private function announce(EcoEvent $event, User $actor): void
    {
        User::query()
            ->where('municipality_id', $event->municipality_id)
            ->where('status', UserStatus::Active)
            ->whereNotNull('email_verified_at')
            ->whereKeyNot($actor->id)
            ->chunkById(500, fn (Collection $residents) => Notification::send($residents, new EcoEventAnnounced($event)));
    }

    /**
     * @return Collection<int, User>
     */
    private function registrants(EcoEvent $event): Collection
    {
        return User::query()
            ->whereIn('id', $event->registrations()->whereNull('checked_in_at')->select('user_id'))
            ->where('status', UserStatus::Active)
            ->get();
    }

    private function checkInClosedMessage(EcoEvent $event): string
    {
        if ($event->status !== EcoEventStatus::Published) {
            return 'Only published events take check-ins.';
        }

        return now()->lt($event->checkInOpensAt())
            ? sprintf('Check-in opens %d minutes before the event starts.', (int) config('ecomap.events.check_in_opens_minutes', 60))
            : 'Check-in for this event has closed.';
    }
}
