<?php

namespace App\Http\Controllers\Api\V1\Menro;

use App\Enums\ConcernPriority;
use App\Http\Controllers\Controller;
use App\Http\Resources\V1\ConcernDetailResource;
use App\Http\Resources\V1\ConcernSummaryResource;
use App\Models\EnvironmentalConcern;
use App\Models\User;
use App\Services\ConcernWorkflowService;
use App\Services\Jurisdiction;
use App\Support\ConcernFilters;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;

/**
 * Report management for MENRO personnel. Administrators see every report
 * of their municipality; staff see the reports assigned to them.
 */
class ConcernController extends Controller
{
    public function index(Request $request, Jurisdiction $jurisdiction): AnonymousResourceCollection
    {
        Gate::authorize('access-menro');
        $request->validate(ConcernFilters::rules());

        /** @var User $user */
        $user = $request->user();

        $query = EnvironmentalConcern::query()
            ->visibleTo($user)
            ->with(['category', 'municipality:id,name', 'barangay:id,name', 'reporter:id,name', 'assignee:id,name', 'evidence']);

        if ($request->filled('municipality_id')) {
            $municipalityId = $request->integer('municipality_id');
            abort_unless($jurisdiction->worksInMunicipality($user, $municipalityId), 403, 'You do not have access to this municipality.');
            $query->where('municipality_id', $municipalityId);
        } else {
            $jurisdiction->restrictToMunicipalities($query, $jurisdiction->officeMunicipalityIds($user));
        }

        ConcernFilters::apply($query, $request);
        ConcernFilters::sort($query, $request);

        return ConcernSummaryResource::collection($query->paginate(ConcernFilters::perPage($request))->withQueryString());
    }

    public function show(EnvironmentalConcern $concern): ConcernDetailResource
    {
        $this->ensureVisible($concern);

        return new ConcernDetailResource($concern->load(ConcernDetailResource::RELATIONS));
    }

    /**
     * Update the MENRO-assigned priority.
     */
    public function update(Request $request, EnvironmentalConcern $concern, ConcernWorkflowService $workflow): ConcernDetailResource
    {
        $this->ensureVisible($concern);
        Gate::authorize('manage', $concern);

        $validated = $request->validate([
            'priority' => ['required', Rule::enum(ConcernPriority::class)],
        ]);

        /** @var User $user */
        $user = $request->user();
        $workflow->setPriority($concern, ConcernPriority::from($validated['priority']), $user);

        return new ConcernDetailResource($concern->fresh(ConcernDetailResource::RELATIONS));
    }
}
