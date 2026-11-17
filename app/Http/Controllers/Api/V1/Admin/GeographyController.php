<?php

namespace App\Http\Controllers\Api\V1\Admin;

use App\Http\Controllers\Api\V1\ApiController;
use App\Http\Requests\Api\V1\Admin\StoreDistrictRequest;
use App\Http\Requests\Api\V1\Admin\StoreProvinceRequest;
use App\Models\District;
use App\Models\MenroOffice;
use App\Models\Province;
use App\Models\User;
use App\Permissions\V1\Abilities;
use App\Services\ActivityLogger;
use Illuminate\Http\JsonResponse;

/**
 * @group Administration
 *
 * Provinces, districts, and offices used by onboarding and role forms.
 */
class GeographyController extends ApiController
{
    public function index(): JsonResponse
    {
        $this->authorize(Abilities::ManageOffice);

        return response()->json(['data' => [
            'provinces' => Province::query()->with('districts:id,province_id,name')->orderBy('name')->get(['id', 'name', 'region'])->map(fn (Province $province) => [
                'id' => $province->id,
                'name' => $province->name,
                'region' => $province->region,
                'districts' => $province->districts->map(fn (District $district) => ['id' => $district->id, 'name' => $district->name])->values(),
            ])->values(),
            'offices' => MenroOffice::query()->with('municipality:id,name')->orderBy('name')->get()->map(fn (MenroOffice $office) => [
                'id' => $office->id,
                'name' => $office->name,
                'municipality_id' => $office->municipality_id,
                'municipality' => $office->municipality->name,
                'is_active' => $office->is_active,
            ])->values(),
        ]]);
    }

    public function storeProvince(StoreProvinceRequest $request, ActivityLogger $activity): JsonResponse
    {
        $province = Province::query()->create($request->validated());

        /** @var User $actor */
        $actor = $request->user();
        $activity->log('province.created', $province, ['name' => $province->name], $actor);

        return response()->json(['data' => ['id' => $province->id, 'name' => $province->name, 'region' => $province->region, 'districts' => []]], 201);
    }

    public function storeDistrict(StoreDistrictRequest $request, ActivityLogger $activity): JsonResponse
    {
        $district = District::query()->create($request->validated());

        /** @var User $actor */
        $actor = $request->user();
        $activity->log('district.created', $district, ['name' => $district->name], $actor);

        return response()->json(['data' => ['id' => $district->id, 'province_id' => $district->province_id, 'name' => $district->name]], 201);
    }
}
