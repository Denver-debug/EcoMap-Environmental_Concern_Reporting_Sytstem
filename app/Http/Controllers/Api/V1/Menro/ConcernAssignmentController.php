<?php

namespace App\Http\Controllers\Api\V1\Menro;

use App\Http\Controllers\Api\V1\ApiController;
use App\Http\Requests\Api\V1\Menro\StoreConcernAssignmentRequest;
use App\Http\Resources\V1\ConcernDetailResource;
use App\Models\EnvironmentalConcern;
use App\Models\User;
use App\Services\ConcernWorkflowService;
use Carbon\CarbonImmutable;

/**
 * @group MENRO
 */
class ConcernAssignmentController extends ApiController
{
    public function store(StoreConcernAssignmentRequest $request, EnvironmentalConcern $concern, ConcernWorkflowService $workflow): ConcernDetailResource
    {
        $validated = $request->validated();

        /** @var User $user */
        $user = $request->user();

        $workflow->assign(
            $concern,
            User::query()->findOrFail($request->integer('assigned_to_id')),
            $user,
            isset($validated['target_date']) ? CarbonImmutable::parse($validated['target_date']) : null,
            $validated['note'] ?? null,
        );

        return new ConcernDetailResource($concern->fresh(ConcernDetailResource::RELATIONS));
    }
}
