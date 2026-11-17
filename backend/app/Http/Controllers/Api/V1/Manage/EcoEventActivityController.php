<?php

namespace App\Http\Controllers\Api\V1\Manage;

use App\Http\Controllers\Api\V1\ApiController;
use App\Http\Requests\Api\V1\Manage\StoreEcoEventCheckInRequest;
use App\Http\Requests\Api\V1\Manage\StoreEcoEventTransitionRequest;
use App\Http\Resources\V1\EcoEventResource;
use App\Models\EcoEvent;
use App\Models\EcoEventRegistration;
use App\Models\User;
use App\Services\EcoEventService;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/**
 * @group Eco Event Management
 *
 * Publishing and cancelling events, the attendance list, and check-in.
 */
class EcoEventActivityController extends ApiController
{
    /**
     * Publish a draft (every resident of the municipality is told) or
     * cancel an event (registrants are told the reason).
     */
    public function transition(StoreEcoEventTransitionRequest $request, EcoEvent $event, EcoEventService $events): EcoEventResource
    {
        $validated = $request->validated();

        /** @var User $user */
        $user = $request->user();
        $events->apply($event, $validated['action'], $user, $validated['reason'] ?? null);

        return new EcoEventResource(EcoEvent::query()
            ->with(['municipality:id,name,timezone', 'barangay:id,name'])
            ->withCount([
                'registrations',
                'registrations as attended_count' => fn (Builder $attended) => $attended->whereNotNull('checked_in_at'),
            ])
            ->findOrFail($event->id));
    }

    /**
     * Registered residents, newest check-ins first, then by registration.
     *
     * @queryParam search string Matches the resident's name. Example: Santos
     * @queryParam attended string yes or no. Example: no
     * @queryParam per_page integer Rows per page, 1 to 100. Example: 25
     * @queryParam page integer The page number. Example: 1
     */
    public function registrations(Request $request, EcoEvent $event): JsonResponse
    {
        $this->authorize('view', $event);
        $request->validate([
            'search' => ['nullable', 'string', 'max:100'],
            'attended' => ['nullable', Rule::in(['yes', 'no'])],
            'per_page' => ['nullable', 'integer', 'min:1', 'max:100'],
        ]);

        $registrations = $event->registrations()
            ->with(['user:id,name', 'barangay:id,name', 'checkedInBy:id,name'])
            ->when($request->filled('search'), fn (Builder $named) => $named->whereHas('user', fn (Builder $user) => $user
                ->where('name', 'like', '%'.addcslashes($request->string('search')->toString(), '%_\\').'%')))
            ->when($request->filled('attended'), fn (Builder $attended) => $request->string('attended')->toString() === 'yes'
                ? $attended->whereNotNull('checked_in_at')
                : $attended->whereNull('checked_in_at'))
            ->orderByRaw('checked_in_at IS NULL')
            ->orderByDesc('checked_in_at')
            ->orderBy('registered_at')
            ->orderBy('id')
            ->paginate($request->integer('per_page', 25));

        return response()->json([
            'data' => $registrations->getCollection()->map(fn (EcoEventRegistration $registration) => $this->presentAttendee($registration))->values(),
            'meta' => $this->paginationMeta($registrations),
        ]);
    }

    /**
     * Check a resident in by their ticket (scanned or typed) or from the
     * attendance list. Credits the event's EcoPoints once; repeating a
     * check-in reports already_checked_in instead.
     */
    public function checkIn(StoreEcoEventCheckInRequest $request, EcoEvent $event, EcoEventService $events): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();

        if ($request->filled('ticket')) {
            $registration = EcoEventRegistration::query()
                ->where('ticket_code', EcoEventRegistration::normalizeTicketCode($request->string('ticket')->toString()))
                ->first();
            $method = 'ticket';
        } else {
            $registration = $event->registrations()->whereKey($request->integer('registration_id'))->first();
            $method = 'roster';
        }

        if ($registration === null) {
            throw ValidationException::withMessages(['ticket' => 'No registration matches this ticket.']);
        }

        $result = $events->checkIn($event, $registration, $user, $method);

        return response()->json(['data' => [
            'registration' => $this->presentAttendee($result['registration']->load(['user:id,name', 'barangay:id,name', 'checkedInBy:id,name'])),
            'already_checked_in' => $result['already_checked_in'],
            'points_awarded' => $result['points_awarded'],
        ]]);
    }

    /**
     * Staff see full names so they can confirm who holds the ticket.
     *
     * @return array<string, mixed>
     */
    private function presentAttendee(EcoEventRegistration $registration): array
    {
        return [
            'id' => $registration->id,
            'user' => ['id' => $registration->user->id, 'name' => $registration->user->name],
            'barangay' => $registration->barangay?->name,
            'registered_at' => $registration->registered_at->toIso8601String(),
            'checked_in_at' => $registration->checked_in_at?->toIso8601String(),
            'check_in_method' => $registration->check_in_method,
            'checked_in_by' => $registration->checkedInBy?->name,
        ];
    }
}
