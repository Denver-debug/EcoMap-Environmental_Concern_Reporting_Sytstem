<?php

namespace App\Http\Controllers\Api\V1\Admin;

use App\Http\Controllers\Api\V1\ApiController;
use App\Http\Requests\Api\V1\Admin\StoreBrandingAssetRequest;
use App\Models\User;
use App\Permissions\V1\Abilities;
use App\Services\BrandingAssetStorage;
use App\Services\RecentAuthentication;
use App\Services\SystemSettings;
use App\Support\SettingsRegistry;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * @group Administration
 *
 * Upload, replace, and remove logos and the favicon. Raster images only:
 * SVG can carry scripts, so it is refused.
 */
class BrandingAssetController extends ApiController
{
    public function store(StoreBrandingAssetRequest $request, string $slot, BrandingAssetStorage $storage, SystemSettings $settings): JsonResponse
    {
        /** @var User $actor */
        $actor = $request->user();
        $storage->store($slot, $request->file('file'), $actor);

        return response()->json(['data' => ['slot' => $slot, 'url' => $settings->public()['branding']['assets'][$slot]]], 201);
    }

    public function destroy(Request $request, string $slot, BrandingAssetStorage $storage, RecentAuthentication $confirmation): JsonResponse
    {
        $this->authorize(Abilities::ManagePlatform);
        $confirmation->ensure($request);
        abort_unless(in_array($slot, SettingsRegistry::ASSET_SLOTS, true), 404);

        /** @var User $actor */
        $actor = $request->user();
        $storage->remove($slot, $actor);

        return response()->json(['data' => ['slot' => $slot, 'url' => null]]);
    }
}
