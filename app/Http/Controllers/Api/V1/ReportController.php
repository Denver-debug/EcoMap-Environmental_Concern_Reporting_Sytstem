<?php

namespace App\Http\Controllers\Api\V1;

use App\Enums\ConcernStatus;
use App\Http\Filters\V1\ConcernFilter;
use App\Http\Requests\Api\V1\StoreConcernRequest;
use App\Http\Resources\V1\ConcernDetailResource;
use App\Http\Resources\V1\ConcernSummaryResource;
use App\Models\EnvironmentalConcern;
use App\Models\User;
use App\Services\ConcernWorkflowService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

/**
 * @group Reports
 *
 * The signed-in user's own reports.
 */
class ReportController extends ApiController
{
    /**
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
    public function index(Request $request, ConcernFilter $filters): AnonymousResourceCollection
    {
        $request->validate($filters->rules());

        /** @var User $user */
        $user = $request->user();

        $query = EnvironmentalConcern::query()
            ->whereBelongsTo($user, 'reporter')
            ->with(['category', 'municipality:id,name', 'barangay:id,name', 'evidence'])
            ->filter($filters);

        return ConcernSummaryResource::collection($query->paginate($filters->perPage(10))->withQueryString());
    }

    /**
     * Counts for the community dashboard. Each report is counted once.
     */
    public function summary(Request $request): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();

        $counts = EnvironmentalConcern::query()
            ->whereBelongsTo($user, 'reporter')
            ->selectRaw('status, count(*) as aggregate')
            ->groupBy('status')
            ->pluck('aggregate', 'status')
            ->map(fn ($count) => (int) $count);

        $sum = fn (array $statuses) => array_sum(array_map(fn (ConcernStatus $status) => $counts[$status->value] ?? 0, $statuses));

        return response()->json(['data' => [
            'total' => $counts->sum(),
            'in_review' => $sum(ConcernStatus::pendingVerification()),
            'in_response' => $sum([ConcernStatus::Verified, ConcernStatus::Assigned, ConcernStatus::InProgress]),
            'resolved' => $sum([ConcernStatus::Resolved]),
            'not_accepted' => $sum([ConcernStatus::Rejected, ConcernStatus::Duplicate]),
        ]]);
    }

    public function store(StoreConcernRequest $request, ConcernWorkflowService $workflow): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();

        $concern = $workflow->submit(
            $user,
            [
                'municipality_id' => $request->integer('municipality_id'),
                'barangay_id' => $request->filled('barangay_id') ? $request->integer('barangay_id') : null,
                'concern_category_id' => $request->integer('concern_category_id'),
                'description' => $request->string('description')->trim()->toString(),
                'location_description' => $request->filled('location_description') ? $request->string('location_description')->trim()->toString() : null,
                'location_address' => $request->filled('location_address') ? $request->string('location_address')->trim()->toString() : null,
                'latitude' => $request->float('latitude'),
                'longitude' => $request->float('longitude'),
                'location_source' => $request->string('location_source')->toString(),
                // Validated input only: accuracy is excluded unless the pin is an unmoved GPS fix.
                'location_accuracy_m' => is_numeric($accuracy = $request->validated('location_accuracy_m')) ? (int) round((float) $accuracy) : null,
            ],
            $request->file('photos', []),
        );

        return (new ConcernDetailResource($concern->fresh(ConcernDetailResource::RELATIONS)))
            ->response()
            ->setStatusCode(201);
    }

    public function show(EnvironmentalConcern $concern): ConcernDetailResource
    {
        $this->ensureVisible($concern);

        return new ConcernDetailResource($concern->load(ConcernDetailResource::RELATIONS));
    }
}
