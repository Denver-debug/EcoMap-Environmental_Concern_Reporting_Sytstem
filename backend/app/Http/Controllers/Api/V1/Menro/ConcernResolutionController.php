<?php

namespace App\Http\Controllers\Api\V1\Menro;

use App\Http\Controllers\Api\V1\ApiController;
use App\Http\Requests\Api\V1\Menro\StoreConcernResolutionRequest;
use App\Http\Resources\V1\ConcernDetailResource;
use App\Models\EnvironmentalConcern;
use App\Models\User;
use App\Services\ConcernWorkflowService;
use Illuminate\Http\JsonResponse;

/**
 * @group MENRO
 */
class ConcernResolutionController extends ApiController
{
    public function store(StoreConcernResolutionRequest $request, EnvironmentalConcern $concern, ConcernWorkflowService $workflow): JsonResponse
    {
        $validated = $request->validated();

        /** @var User $user */
        $user = $request->user();

        $workflow->resolve($concern, $user, $validated['description'], $request->file('photos', []));

        return (new ConcernDetailResource($concern->fresh(ConcernDetailResource::RELATIONS)))
            ->response()
            ->setStatusCode(201);
    }
}
