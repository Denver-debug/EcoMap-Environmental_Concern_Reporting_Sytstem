<?php

namespace App\Http\Controllers\Api\V1;

use App\Services\BrandingAssetStorage;
use App\Support\SettingsRegistry;
use Symfony\Component\HttpFoundation\Response;

/**
 * @group Directory
 *
 * @unauthenticated
 *
 * Public logo and favicon files (needed on the sign-in page).
 */
class BrandingController extends ApiController
{
    public function __invoke(string $slot, BrandingAssetStorage $storage): Response
    {
        abort_unless(in_array($slot, SettingsRegistry::ASSET_SLOTS, true), 404);

        return $storage->response($slot);
    }
}
