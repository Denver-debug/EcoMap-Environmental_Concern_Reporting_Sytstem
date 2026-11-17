<?php

namespace App\Http\Controllers\Api\V1\Menro;

use App\Enums\ConcernStatus;
use App\Http\Controllers\Api\V1\ApiController;
use App\Http\Requests\Api\V1\Menro\StoreConcernTransitionRequest;
use App\Http\Resources\V1\ConcernDetailResource;
use App\Models\EnvironmentalConcern;
use App\Models\User;
use App\Services\ConcernWorkflowService;

/**
 * @group MENRO
 *
 * Verification-stage status changes and starting work.
 */
class ConcernTransitionController extends ApiController
{
    public function store(StoreConcernTransitionRequest $request, EnvironmentalConcern $concern, ConcernWorkflowService $workflow): ConcernDetailResource
    {
        $validated = $request->validated();
        $status = $request->status();

        // Starting work belongs to whoever responds; every other change is administrative.
        $this->authorize($status === ConcernStatus::InProgress ? 'respond' : 'manage', $concern);

        $duplicateOf = $request->filled('duplicate_of_id')
            ? EnvironmentalConcern::query()->find($request->integer('duplicate_of_id'))
            : null;

        /** @var User $user */
        $user = $request->user();

        $workflow->transition($concern, $status, $user, $validated['note'] ?? null, $validated['internal_note'] ?? null, $duplicateOf);

        return new ConcernDetailResource($concern->fresh(ConcernDetailResource::RELATIONS));
    }
}
