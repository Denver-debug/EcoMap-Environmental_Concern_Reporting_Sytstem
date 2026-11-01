<?php

namespace App\Http\Resources\V1;

use App\Services\SystemSettings;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * Wraps {@see SystemSettings::public()}.
 *
 * @property array<string, mixed> $resource
 */
class PublicSettingsResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return $this->resource;
    }
}
