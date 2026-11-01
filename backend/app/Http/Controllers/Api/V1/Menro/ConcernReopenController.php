<?php

namespace App\Http\Controllers\Api\V1\Menro;

use App\Http\Controllers\Api\V1\ApiController;
use App\Http\Requests\Api\V1\Menro\StoreConcernReopenRequest;
use App\Http\Resources\V1\ConcernDetailResource;
use App\Models\EnvironmentalConcern;
use App\Models\User;
use App\Services\ConcernWorkflowService;

/**
 * @group MENRO
 */
class ConcernReopenController extends ApiController
{
    public function store(StoreConcernReopenRequest $request, EnvironmentalConcern $concern, ConcernWorkflowService $workflow): ConcernDetailResource
    {
        $validated = $request->validated();

        /** @var User $user */
        $user = $request->user();

        $workflow->reopen($concern, $user, $validated['reason']);

        return new ConcernDetailResource($concern->fresh(ConcernDetailResource::RELATIONS));
    }
}
