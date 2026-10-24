<?php

namespace App\Http\Resources;

use App\Models\Municipality;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin Municipality
 */
class MunicipalityResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'name' => $this->name,
            'slug' => $this->slug,
            'psgc_code' => $this->psgc_code,
            'timezone' => $this->timezone,
            'province' => $this->whenLoaded('province', fn () => ['id' => $this->province->id, 'name' => $this->province->name]),
            'district' => $this->whenLoaded('district', fn () => $this->district ? ['id' => $this->district->id, 'name' => $this->district->name] : null),
            'center' => $this->hasMapCenter() ? ['lat' => (float) $this->center_lat, 'lng' => (float) $this->center_lng] : null,
            'default_zoom' => $this->default_zoom,
            'has_boundary' => $this->boundary_geojson !== null && $this->boundary_geojson !== '',
            'boundary_verified' => $this->boundary_verified,
            'boundary_source' => $this->boundary_source,
            'is_active' => $this->is_active,
            'is_demo' => $this->is_demo,
            'onboarded_at' => $this->onboarded_at?->toIso8601String(),
            'office' => $this->whenLoaded('office', fn () => $this->office ? new MenroOfficeResource($this->office) : null),
            'barangays_count' => $this->whenCounted('barangays'),
        ];
    }
}
