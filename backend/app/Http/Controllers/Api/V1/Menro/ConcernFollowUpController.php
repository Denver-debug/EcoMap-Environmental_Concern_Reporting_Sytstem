<?php

namespace App\Http\Controllers\Api\V1\Menro;

use App\Http\Controllers\Api\V1\ApiController;
use App\Http\Requests\Api\V1\Menro\CloseConcernFollowUpRequest;
use App\Http\Resources\V1\ConcernDetailResource;
use App\Models\EnvironmentalConcern;
use App\Models\User;
use App\Services\ConcernWorkflowService;

/**
 * @group MENRO
 */
class ConcernFollowUpController extends ApiController
{
    /**
     * Keep the report resolved after reviewing the reporter's follow-up.
     * The reply is shown to the reporter. To act on it instead, reopen the
     * report, which closes the follow-up.
     */
    public function close(CloseConcernFollowUpRequest $request, EnvironmentalConcern $concern, ConcernWorkflowService $workflow): ConcernDetailResource
    {
        /** @var User $user */
        $user = $request->user();

        $workflow->closeFollowUp($concern, $user, $request->string('reply')->trim()->toString());

        return new ConcernDetailResource($concern->fresh(ConcernDetailResource::RELATIONS));
    }
}
