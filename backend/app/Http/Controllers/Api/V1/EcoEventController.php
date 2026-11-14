<?php

namespace App\Http\Controllers\Api\V1;

use App\Enums\EcoEventStatus;
use App\Http\Resources\V1\EcoEventResource;
use App\Models\EcoEvent;
use App\Models\User;
use App\Services\EcoEventService;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Http\Response;
use Illuminate\Validation\Rule;

/**
 * @group Eco Events
 *
 * Clean-ups, tree planting, and other activities in the resident's
 * municipality. Registering gives a ticket; MENRO staff scan it at the
 * event to record attendance and credit EcoPoints.
 */
class EcoEventController extends ApiController
{
    /**
     * Events open to the resident: upcoming (default, soonest first), the
     * ones they registered for (mine), or past events.
     *
     * @queryParam filter string upcoming, mine, or past. Example: upcoming
     * @queryParam per_page integer Events per page, 1 to 50. Example: 12
     */
    public function index(Request $request): AnonymousResourceCollection
    {
        $request->validate([
            'filter' => ['nullable', Rule::in(['upcoming', 'mine', 'past'])],
            'per_page' => ['nullable', 'integer', 'min:1', 'max:50'],
        ]);

        /** @var User $user */
        $user = $request->user();
        $now = now();

        $query = EcoEvent::query()
            // Residents without a municipality have no local events.
            ->where('municipality_id', $user->municipality_id ?? 0)
            ->with(['municipality:id,name,timezone', 'barangay:id,name', 'registrations' => fn ($registration) => $registration->where('user_id', $user->id)])
            ->withCount('registrations');

        match ($request->string('filter', 'upcoming')->toString()) {
            'mine' => $query->where('status', '!=', EcoEventStatus::Draft)
                ->whereHas('registrations', fn (Builder $mine) => $mine->where('user_id', $user->id))
                ->orderByDesc('starts_at'),
            'past' => $query->where('status', EcoEventStatus::Published)->where('ends_at', '<=', $now)->orderByDesc('starts_at'),
            default => $query->where('status', EcoEventStatus::Published)->where('ends_at', '>', $now)->orderBy('starts_at'),
        };

        return EcoEventResource::collection($query->orderBy('id')->paginate($request->integer('per_page', 12))->withQueryString());
    }

    /**
     * One event, with the resident's ticket when they registered and how
     * many neighbours from their barangay are going.
     */
    public function show(Request $request, EcoEvent $event): JsonResponse
    {
        abort_unless($this->isAble('attend', $event), 404);

        /** @var User $user */
        $user = $request->user();

        $event->load(['municipality:id,name,timezone', 'barangay:id,name', 'registrations' => fn ($registration) => $registration->where('user_id', $user->id)])
            ->loadCount([
                'registrations',
                'registrations as attended_count' => fn (Builder $attended) => $attended->whereNotNull('checked_in_at'),
            ]);

        $neighbors = $user->barangay_id === null ? 0 : $event->registrations()
            ->where('barangay_id', $user->barangay_id)
            ->where('user_id', '!=', $user->id)
            ->count();

        return response()->json(['data' => [
            ...(new EcoEventResource($event))->resolve($request),
            'neighbors_going' => $neighbors,
        ]]);
    }

    /**
     * Register and receive a ticket. Registering again returns the same ticket.
     */
    public function register(Request $request, EcoEvent $event, EcoEventService $events): JsonResponse
    {
        abort_unless($this->isAble('attend', $event), 404);

        /** @var User $user */
        $user = $request->user();
        $registration = $events->register($event, $user);

        return response()->json(['data' => [
            'id' => $registration->id,
            'ticket_code' => $registration->ticket_code,
            'registered_at' => $registration->registered_at->toIso8601String(),
            'checked_in_at' => $registration->checked_in_at?->toIso8601String(),
        ]], $registration->wasRecentlyCreated ? 201 : 200);
    }

    /**
     * Give up a place, before check-in and before the event ends.
     */
    public function withdraw(Request $request, EcoEvent $event, EcoEventService $events): Response
    {
        abort_unless($this->isAble('attend', $event), 404);

        /** @var User $user */
        $user = $request->user();
        $events->withdraw($event, $user);

        return response()->noContent();
    }
}
