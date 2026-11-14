<?php

namespace App\Http\Controllers\Api\V1\Manage;

use App\Http\Controllers\Api\V1\ApiController;
use App\Http\Filters\V1\EcoEventFilter;
use App\Http\Requests\Api\V1\Manage\ReplaceEcoEventRequest;
use App\Http\Requests\Api\V1\Manage\StoreEcoEventRequest;
use App\Http\Resources\V1\EcoEventResource;
use App\Models\EcoEvent;
use App\Models\User;
use App\Services\EcoEventService;
use App\Services\Jurisdiction;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

/**
 * @group Eco Event Management
 *
 * Planning eco events. MENRO administrators manage their municipality's
 * events and system administrators manage all of them; MENRO staff can
 * open events to check residents in.
 */
class EcoEventController extends ApiController
{
    /**
     * @queryParam status string draft, published, or cancelled. Example: published
     * @queryParam type string Event type. Example: coastal_clean_up
     * @queryParam when string upcoming or past. Example: upcoming
     * @queryParam municipality_id integer Municipality id.
     * @queryParam search string Matches the title or place.
     * @queryParam sort string title, startsAt, createdAt, or updatedAt; prefix with - for descending. Example: -startsAt
     * @queryParam per_page integer Rows per page, 1 to 100.
     * @queryParam page integer The page number. Example: 1
     */
    public function index(Request $request, Jurisdiction $jurisdiction, EcoEventFilter $filters): AnonymousResourceCollection
    {
        $this->authorize('viewAny', EcoEvent::class);
        $request->validate($filters->rules());

        /** @var User $user */
        $user = $request->user();
        $municipalityIds = $jurisdiction->officeMunicipalityIds($user);

        $query = $this->withStats(EcoEvent::query())
            ->with(['municipality:id,name,timezone', 'barangay:id,name'])
            ->when($municipalityIds !== null, fn (Builder $scoped) => $scoped->whereIn('municipality_id', $municipalityIds ?? []))
            ->filter($filters);

        return EcoEventResource::collection($query->paginate($request->integer('per_page', 15))->withQueryString());
    }

    public function store(StoreEcoEventRequest $request, EcoEventService $events): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();

        $event = $events->create($request->eventAttributes(), $user);

        return (new EcoEventResource($this->present($event)))->response()->setStatusCode(201);
    }

    public function show(EcoEvent $event): EcoEventResource
    {
        $this->authorize('view', $event);

        return new EcoEventResource($this->present($event));
    }

    public function replace(ReplaceEcoEventRequest $request, EcoEvent $event, EcoEventService $events): EcoEventResource
    {
        /** @var User $user */
        $user = $request->user();

        return new EcoEventResource($this->present($events->update($event, $request->eventAttributes(), $user)));
    }

    private function present(EcoEvent $event): EcoEvent
    {
        return $this->withStats(EcoEvent::query())
            ->with(['municipality:id,name,timezone', 'barangay:id,name', 'createdBy:id,name', 'updatedBy:id,name'])
            ->findOrFail($event->id);
    }

    /**
     * @param  Builder<EcoEvent>  $query
     * @return Builder<EcoEvent>
     */
    private function withStats(Builder $query): Builder
    {
        return $query->withCount([
            'registrations',
            'registrations as attended_count' => fn (Builder $attended) => $attended->whereNotNull('checked_in_at'),
        ]);
    }
}
