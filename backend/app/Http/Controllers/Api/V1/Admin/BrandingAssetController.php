<?php

namespace App\Http\Controllers\Api\V1\Admin;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Services\BrandingAssetStorage;
use App\Services\SystemSettings;
use App\Support\SettingsRegistry;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;

/**
 * Upload, replace, and remove logos and the favicon. Raster images only:
 * SVG can carry scripts, so it is refused.
 */
class BrandingAssetController extends Controller
{
    public function store(Request $request, string $slot, BrandingAssetStorage $storage, SystemSettings $settings): JsonResponse
    {
        Gate::authorize('manage-platform');
        abort_unless(in_array($slot, SettingsRegistry::ASSET_SLOTS, true), 404);

        $favicon = $slot === 'favicon';
        $request->validate([
            'file' => [
                'required',
                'file',
                'image',
                $favicon ? 'mimes:png,webp' : 'mimes:png,jpg,jpeg,webp',
                'max:2048',
                $favicon ? 'dimensions:min_width=32,min_height=32,max_width=2048,max_height=2048,ratio=1' : 'dimensions:min_width=32,min_height=32,max_width=4096,max_height=4096',
            ],
        ], [
            'file.mimes' => $favicon ? 'The favicon must be a PNG or WebP image.' : 'Logos must be PNG, JPG, or WebP images. SVG is not accepted.',
            'file.max' => 'The image must be 2 MB or smaller.',
            'file.dimensions' => $favicon ? 'The favicon must be square and at least 32 × 32 pixels.' : 'The image must be between 32 and 4096 pixels on each side.',
        ]);

        /** @var User $actor */
        $actor = $request->user();
        $storage->store($slot, $request->file('file'), $actor);

        return response()->json(['data' => ['slot' => $slot, 'url' => $settings->public()['branding']['assets'][$slot]]], 201);
    }

    public function destroy(Request $request, string $slot, BrandingAssetStorage $storage): JsonResponse
    {
        Gate::authorize('manage-platform');
        abort_unless(in_array($slot, SettingsRegistry::ASSET_SLOTS, true), 404);

        /** @var User $actor */
        $actor = $request->user();
        $storage->remove($slot, $actor);

        return response()->json(['data' => ['slot' => $slot, 'url' => null]]);
    }
}
