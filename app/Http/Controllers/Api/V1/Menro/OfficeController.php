<?php

namespace App\Http\Controllers\Api\V1\Menro;

use App\Http\Controllers\Api\V1\ApiController;
use App\Http\Controllers\Concerns\ResolvesMunicipality;
use App\Http\Requests\Api\V1\Menro\ReplaceOfficeRequest;
use App\Http\Resources\V1\MunicipalityResource;
use App\Models\User;
use App\Permissions\V1\Abilities;
use App\Services\ActivityLogger;
use App\Services\Jurisdiction;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * @group MENRO
 *
 * Office-level settings a MENRO administrator may change.
 */
class OfficeController extends ApiController
{
    use ResolvesMunicipality;

    public function show(Request $request, Jurisdiction $jurisdiction): JsonResponse
    {
        $this->authorize(Abilities::ManageOffice);

        /** @var User $user */
        $user = $request->user();
        $municipality = $this->resolveMunicipality($request, $jurisdiction->managedMunicipalityIds($user));

        return response()->json(['data' => (new MunicipalityResource($municipality->load(['province', 'district', 'office'])->loadCount('barangays')))->resolve($request)]);
    }

    public function replace(ReplaceOfficeRequest $request, ActivityLogger $activity): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();
        $municipality = $request->municipality();
        $validated = $request->validated();

        $office = $municipality->office()->firstOrCreate([], ['name' => $validated['name']]);
        $office->fill($validated)->save();

        $activity->log('office.updated', $office, ['fields' => array_keys($validated)], $user, $municipality->id);

        return response()->json(['data' => (new MunicipalityResource($municipality->load(['province', 'district', 'office'])->loadCount('barangays')))->resolve($request)]);
    }
}
