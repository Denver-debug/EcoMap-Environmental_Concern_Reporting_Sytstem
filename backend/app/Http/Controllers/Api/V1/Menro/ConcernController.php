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
 * @group MENRO
 *
 * Report management for MENRO personnel. Administrators see every report
 * of their municipality; staff see the reports assigned to them.
 */
class ConcernController extends ApiController
{
    /**
     * @queryParam municipality_id integer Municipality id, within your jurisdiction.
     * @queryParam status string Report statuses, comma-separated. Example: submitted,verified
     * @queryParam category_id integer Concern category id. Example: 1
     * @queryParam barangay_id integer Barangay id. Example: 1
     * @queryParam assigned_to string "unassigned", or a staff member's id.
     * @queryParam priority string normal or high. Example: high
     * @queryParam from string Submitted on or after this date. Example: 2026-10-01
     * @queryParam to string Submitted on or before this date. Example: 2026-10-31
     * @queryParam search string Matches the reference, description, or location.
     * @queryParam attention boolean Only reports that need MENRO attention. Example: 0
     * @queryParam sort string newest, oldest, reference, or updated; or columns such as -submittedAt,reference. Example: newest
     * @queryParam per_page integer Rows per page, 1 to 100.
     * @queryParam page integer The page number. Example: 1
     */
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
