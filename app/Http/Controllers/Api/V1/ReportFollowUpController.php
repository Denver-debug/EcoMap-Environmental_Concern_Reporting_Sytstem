<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Requests\Api\V1\StoreConcernFollowUpRequest;
use App\Http\Resources\V1\ConcernDetailResource;
use App\Models\EnvironmentalConcern;
use App\Models\User;
use App\Services\ConcernWorkflowService;
use Illuminate\Http\JsonResponse;

/**
 * @group Reports
 */
class ReportFollowUpController extends ApiController
{
    /**
     * Tell MENRO a resolved concern persists. Once per resolution, within
     * 14 days of it; MENRO then reopens the report or replies.
     */
    public function store(StoreConcernFollowUpRequest $request, EnvironmentalConcern $concern, ConcernWorkflowService $workflow): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();

        $workflow->requestFollowUp($concern, $user, $request->string('note')->trim()->toString());

        return (new ConcernDetailResource($concern->fresh(ConcernDetailResource::RELATIONS)))
            ->response()
            ->setStatusCode(201);
    }
}
