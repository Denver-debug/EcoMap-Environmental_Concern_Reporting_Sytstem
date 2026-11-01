<?php

namespace App\Http\Controllers\Api\V1\Menro;

use App\Enums\ResponseVisibility;
use App\Http\Controllers\Controller;
use App\Http\Requests\Api\V1\Concerns\ValidatesEvidencePhotos;
use App\Http\Resources\V1\ConcernDetailResource;
use App\Models\EnvironmentalConcern;
use App\Models\User;
use App\Services\ConcernWorkflowService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;

class ConcernResponseController extends Controller
{
    use ValidatesEvidencePhotos;

    public function store(Request $request, EnvironmentalConcern $concern, ConcernWorkflowService $workflow): JsonResponse
    {
        $this->ensureVisible($concern);
        Gate::authorize('respond', $concern);

        $validated = $request->validate([
            'notes' => ['required', 'string', 'min:5', 'max:2000'],
            'visibility' => ['required', Rule::enum(ResponseVisibility::class)],
            'start_work' => ['sometimes', 'boolean'],
            ...$this->photoRules(),
        ], $this->photoMessages());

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
