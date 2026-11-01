<?php

namespace App\Http\Controllers\Api\V1\Menro;

use App\Http\Controllers\Concerns\ResolvesMunicipality;
use App\Http\Controllers\Controller;
use App\Http\Resources\V1\MunicipalityResource;
use App\Models\User;
use App\Services\ActivityLogger;
use App\Services\Jurisdiction;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;

/**
 * Office-level settings a MENRO administrator may change.
 */
class OfficeController extends Controller
{
    use ResolvesMunicipality;

    public function show(Request $request, Jurisdiction $jurisdiction): JsonResponse
    {
        Gate::authorize('manage-office');

        /** @var User $user */
        $user = $request->user();
        $municipality = $this->resolveMunicipality($request, $jurisdiction->managedMunicipalityIds($user));

        return response()->json(['data' => (new MunicipalityResource($municipality->load(['province', 'district', 'office'])->loadCount('barangays')))->resolve($request)]);
    }

    public function update(Request $request, Jurisdiction $jurisdiction, ActivityLogger $activity): JsonResponse
    {
        Gate::authorize('manage-office');

        /** @var User $user */
        $user = $request->user();
        $municipality = $this->resolveMunicipality($request, $jurisdiction->managedMunicipalityIds($user));

        $validated = $request->validate([
            'name' => ['required', 'string', 'max:160'],
            'email' => ['nullable', 'email', 'max:255'],
            'phone' => ['nullable', 'string', 'max:40'],
            'address' => ['nullable', 'string', 'max:255'],
        ]);

        $office = $municipality->office()->firstOrCreate([], ['name' => $validated['name']]);
        $office->fill($validated)->save();

        $activity->log('office.updated', $office, ['fields' => array_keys($validated)], $user, $municipality->id);

        return response()->json(['data' => (new MunicipalityResource($municipality->load(['province', 'district', 'office'])->loadCount('barangays')))->resolve($request)]);
    }
}
