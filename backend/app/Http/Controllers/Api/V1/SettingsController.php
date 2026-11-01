<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Resources\V1\PublicSettingsResource;
use App\Services\SystemSettings;

/**
 * @group Directory
 *
 * @unauthenticated
 *
 * Branding, theme, map defaults, and feature switches every page needs,
 * including the sign-in page. Contains nothing private.
 */
class SettingsController extends ApiController
{
    public function __invoke(SystemSettings $settings): PublicSettingsResource
    {
        return new PublicSettingsResource($settings->public());
    }
}
