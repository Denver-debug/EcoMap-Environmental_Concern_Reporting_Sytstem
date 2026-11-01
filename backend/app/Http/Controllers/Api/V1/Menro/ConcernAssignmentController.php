<?php

namespace App\Http\Controllers\Api\V1\Menro;

use App\Http\Controllers\Controller;
use App\Http\Resources\V1\ConcernDetailResource;
use App\Models\EnvironmentalConcern;
use App\Models\User;
use App\Services\ConcernWorkflowService;
use Carbon\CarbonImmutable;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;

class ConcernAssignmentController extends Controller
{
    public function store(Request $request, EnvironmentalConcern $concern, ConcernWorkflowService $workflow): ConcernDetailResource
    {
        $this->ensureVisible($concern);
        Gate::authorize('manage', $concern);

        $validated = $request->validate([
            'assigned_to_id' => ['required', 'integer', 'exists:users,id'],
            'target_date' => ['nullable', 'date', 'after_or_equal:today'],
            'note' => ['nullable', 'string', 'max:1000'],
        ], [
            'assigned_to_id.exists' => 'Choose an active staff member of this MENRO office.',
        ]);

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
