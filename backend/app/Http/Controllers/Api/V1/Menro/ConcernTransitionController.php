<?php

namespace App\Http\Controllers\Api\V1\Menro;

use App\Enums\ConcernStatus;
use App\Http\Controllers\Controller;
use App\Http\Resources\V1\ConcernDetailResource;
use App\Models\EnvironmentalConcern;
use App\Models\User;
use App\Services\ConcernWorkflowService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;

/**
 * Verification-stage status changes and starting work.
 */
class ConcernTransitionController extends Controller
{
    public function store(Request $request, EnvironmentalConcern $concern, ConcernWorkflowService $workflow): ConcernDetailResource
    {
        $this->ensureVisible($concern);

        $validated = $request->validate([
            'status' => ['required', Rule::in([
                ConcernStatus::UnderVerification->value,
                ConcernStatus::Verified->value,
                ConcernStatus::Rejected->value,
                ConcernStatus::Duplicate->value,
                ConcernStatus::InProgress->value,
            ])],
            'note' => ['nullable', 'string', 'max:1000', Rule::requiredIf($request->input('status') === ConcernStatus::Rejected->value)],
            'internal_note' => ['nullable', 'string', 'max:2000'],
            'duplicate_of_id' => ['nullable', 'integer', Rule::requiredIf($request->input('status') === ConcernStatus::Duplicate->value)],
        ], [
            'note.required' => 'Give the reporter a reason for rejecting the report.',
            'duplicate_of_id.required' => 'Choose the original report this one duplicates.',
        ]);

        $status = ConcernStatus::from($validated['status']);

        // Starting work belongs to whoever responds; every other change is administrative.
        Gate::authorize($status === ConcernStatus::InProgress ? 'respond' : 'manage', $concern);

        $duplicateOf = $request->filled('duplicate_of_id')
            ? EnvironmentalConcern::query()->find($request->integer('duplicate_of_id'))
            : null;

        /** @var User $user */
        $user = $request->user();

        $workflow->transition($concern, $status, $user, $validated['note'] ?? null, $validated['internal_note'] ?? null, $duplicateOf);

        return new ConcernDetailResource($concern->fresh(ConcernDetailResource::RELATIONS));
    }
}
