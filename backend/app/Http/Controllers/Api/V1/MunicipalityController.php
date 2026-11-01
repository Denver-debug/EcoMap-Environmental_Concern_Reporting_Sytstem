<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Resources\V1\BarangayResource;
use App\Http\Resources\V1\MunicipalityResource;
use App\Models\Municipality;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

/**
 * @group Directory
 *
 * @unauthenticated
 *
 * Public directory of the municipalities EcoMap currently serves. Used by
 * registration, report submission, and the public map.
 */
class MunicipalityController extends ApiController
{
    public function index(): AnonymousResourceCollection
    {
        $municipalities = Municipality::query()
            ->withoutBoundary()
            ->active()
            ->with(['province', 'district', 'office'])
            ->orderBy('name')
            ->get();

        return MunicipalityResource::collection($municipalities);
    }

    public function barangays(Municipality $municipality): AnonymousResourceCollection
    {
        abort_unless($municipality->is_active, 404);

        return BarangayResource::collection(
            $municipality->barangays()->active()->orderBy('name')->get(),
        );
    }
}
