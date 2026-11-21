<?php

namespace App\Http\Resources\V1;

use App\Models\Barangay;
use App\Models\RoleAssignment;
use App\Services\Invitations;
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
            // Administration only: the accounts that represent this barangay.
            'officials' => $this->whenLoaded('officialAssignments', fn () => $this->officialAssignments
                ->filter(fn (RoleAssignment $assignment) => $assignment->user !== null)
                ->map(fn (RoleAssignment $assignment) => [
                    'id' => $assignment->user->id,
                    'name' => $assignment->user->name,
                    'email' => $assignment->user->email,
                    'status' => $assignment->user->status->value,
                    'invitation_pending' => app(Invitations::class)->pending($assignment->user),
                ])
                ->values()),
        ];
    }
}
