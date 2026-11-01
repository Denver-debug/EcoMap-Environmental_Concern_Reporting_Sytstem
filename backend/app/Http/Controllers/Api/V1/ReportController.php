<?php

namespace App\Http\Controllers\Api\V1;

use App\Enums\ConcernStatus;
use App\Http\Controllers\Controller;
use App\Http\Requests\Api\V1\StoreConcernRequest;
use App\Http\Resources\V1\ConcernDetailResource;
use App\Http\Resources\V1\ConcernSummaryResource;
use App\Models\EnvironmentalConcern;
use App\Models\User;
use App\Services\ConcernWorkflowService;
use App\Support\ConcernFilters;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

/**
 * The signed-in user's own reports.
 */
class ReportController extends Controller
{
    public function index(Request $request): AnonymousResourceCollection
    {
        $request->validate(ConcernFilters::rules());

        /** @var User $user */
        $user = $request->user();

        $query = EnvironmentalConcern::query()
            ->whereBelongsTo($user, 'reporter')
            ->with(['category', 'municipality:id,name', 'barangay:id,name', 'evidence']);

        ConcernFilters::apply($query, $request);
        ConcernFilters::sort($query, $request);

        return ConcernSummaryResource::collection($query->paginate(ConcernFilters::perPage($request, 10))->withQueryString());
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
