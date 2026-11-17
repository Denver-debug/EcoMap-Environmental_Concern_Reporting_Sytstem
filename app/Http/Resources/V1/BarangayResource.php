<?php

namespace App\Http\Resources\V1;

use App\Models\Barangay;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin Barangay
 */
class BarangayResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'municipality_id' => $this->municipality_id,
            'name' => $this->name,
            'psgc_code' => $this->psgc_code,
            'centroid' => $this->centroid_lat !== null && $this->centroid_lng !== null
                ? ['lat' => (float) $this->centroid_lat, 'lng' => (float) $this->centroid_lng]
                : null,
            'has_boundary' => $this->boundary_geojson !== null && $this->boundary_geojson !== '',
            'is_active' => $this->is_active,
            'concerns_count' => $this->whenCounted('concerns'),
        ];
    }
}
