<?php

namespace App\Http\Controllers\Api\V1\Menro;

use App\Http\Controllers\Api\V1\ApiController;
use App\Http\Filters\V1\ConcernFilter;
use App\Http\Requests\Api\V1\Menro\UpdateConcernPriorityRequest;
use App\Http\Resources\V1\ConcernDetailResource;
use App\Http\Resources\V1\ConcernSummaryResource;
use App\Models\EnvironmentalConcern;
use App\Models\User;
use App\Permissions\V1\Abilities;
use App\Services\ConcernWorkflowService;
use App\Services\Jurisdiction;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

/**
 * Report management for MENRO personnel. Administrators see every report
 * of their municipality; staff see the reports assigned to them.
 */
class ConcernController extends ApiController
{
    public function index(Request $request, Jurisdiction $jurisdiction, ConcernFilter $filters): AnonymousResourceCollection
    {
        $this->authorize(Abilities::AccessMenro);
        $request->validate($filters->rules());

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

        $query->filter($filters);

        return ConcernSummaryResource::collection($query->paginate($filters->perPage())->withQueryString());
    }

    public function show(EnvironmentalConcern $concern): ConcernDetailResource
    {
        // Reporters read their own reports through /reports; this view is for personnel.
        $this->authorize(Abilities::AccessMenro);
        $this->ensureVisible($concern);

        return new ConcernDetailResource($concern->load(ConcernDetailResource::RELATIONS));
    }

    /**
     * Update the MENRO-assigned priority.
     */
    public function update(UpdateConcernPriorityRequest $request, EnvironmentalConcern $concern, ConcernWorkflowService $workflow): ConcernDetailResource
    {
        /** @var User $user */
        $user = $request->user();
        $workflow->setPriority($concern, $request->priority(), $user);

        return new ConcernDetailResource($concern->fresh(ConcernDetailResource::RELATIONS));
    }
}
