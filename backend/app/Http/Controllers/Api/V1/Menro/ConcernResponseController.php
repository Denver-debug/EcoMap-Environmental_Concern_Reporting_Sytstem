<?php

namespace App\Http\Controllers\Api\V1\Menro;

use App\Enums\ResponseVisibility;
use App\Http\Controllers\Api\V1\ApiController;
use App\Http\Requests\Api\V1\Menro\StoreConcernResponseRequest;
use App\Http\Resources\V1\ConcernDetailResource;
use App\Models\EnvironmentalConcern;
use App\Models\User;
use App\Services\ConcernWorkflowService;
use Illuminate\Http\JsonResponse;

/**
 * @group MENRO
 */
class ConcernResponseController extends ApiController
{
    public function store(StoreConcernResponseRequest $request, EnvironmentalConcern $concern, ConcernWorkflowService $workflow): JsonResponse
    {
        $validated = $request->validated();

        /** @var User $user */
        $user = $request->user();

        $workflow->respond(
            $concern,
            $user,
            $validated['notes'],
            ResponseVisibility::from($validated['visibility']),
            $request->file('photos', []),
            $request->boolean('start_work'),
        );

        return (new ConcernDetailResource($concern->fresh(ConcernDetailResource::RELATIONS)))
            ->response()
            ->setStatusCode(201);
    }
}
