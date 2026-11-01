<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Services\BrandingAssetStorage;
use App\Support\SettingsRegistry;
use Symfony\Component\HttpFoundation\Response;

/**
 * Public logo and favicon files (needed on the sign-in page).
 */
class BrandingController extends Controller
{
    public function __invoke(string $slot, BrandingAssetStorage $storage): Response
    {
        abort_unless(in_array($slot, SettingsRegistry::ASSET_SLOTS, true), 404);

        return $storage->response($slot);
    }
}
