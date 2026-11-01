<?php

namespace App\Http\Controllers\Api\V1\Menro;

use App\Http\Controllers\Controller;
use App\Http\Requests\Api\V1\Concerns\ValidatesEvidencePhotos;
use App\Http\Resources\V1\ConcernDetailResource;
use App\Models\EnvironmentalConcern;
use App\Models\User;
use App\Services\ConcernWorkflowService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;

class ConcernResolutionController extends Controller
{
    use ValidatesEvidencePhotos;

    public function store(Request $request, EnvironmentalConcern $concern, ConcernWorkflowService $workflow): JsonResponse
    {
        $this->ensureVisible($concern);
        Gate::authorize('respond', $concern);

        $validated = $request->validate([
            'description' => ['required', 'string', 'min:10', 'max:2000'],
            'evidence_confirmed' => ['accepted'],
            'location_confirmed' => ['accepted'],
            ...$this->photoRules((bool) config('ecomap.resolution_requires_evidence', true)),
        ], [
            'evidence_confirmed.accepted' => 'Confirm that the evidence shows the completed work.',
            'location_confirmed.accepted' => 'Confirm the location and completion details.',
            'photos.required' => 'Attach at least one photo showing the completed work.',
            ...$this->photoMessages(),
        ]);

        /** @var User $user */
        $user = $request->user();

        $workflow->resolve($concern, $user, $validated['description'], $request->file('photos', []));

        return (new ConcernDetailResource($concern->fresh(ConcernDetailResource::RELATIONS)))
            ->response()
            ->setStatusCode(201);
    }
}
