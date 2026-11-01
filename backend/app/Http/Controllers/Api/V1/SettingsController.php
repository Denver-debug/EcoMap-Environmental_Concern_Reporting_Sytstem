<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Resources\V1\PublicSettingsResource;
use App\Services\SystemSettings;

/**
 * Branding, theme, map defaults, and feature switches every page needs,
 * including the sign-in page. Contains nothing private.
 */
class SettingsController extends Controller
{
    public function __invoke(SystemSettings $settings): PublicSettingsResource
    {
        return new PublicSettingsResource($settings->public());
    }
}
