<?php

namespace App\Http\Controllers\Api\V1\Menro;

use App\Http\Controllers\Controller;
use App\Http\Resources\V1\ConcernDetailResource;
use App\Models\EnvironmentalConcern;
use App\Models\User;
use App\Services\ConcernWorkflowService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;

class ConcernReopenController extends Controller
{
    public function store(Request $request, EnvironmentalConcern $concern, ConcernWorkflowService $workflow): ConcernDetailResource
    {
        $this->ensureVisible($concern);
        Gate::authorize('manage', $concern);

        $validated = $request->validate([
            'reason' => ['required', 'string', 'min:5', 'max:1000'],
        ]);

        /** @var User $user */
        $user = $request->user();

        $workflow->reopen($concern, $user, $validated['reason']);

        return new ConcernDetailResource($concern->fresh(ConcernDetailResource::RELATIONS));
    }
}
