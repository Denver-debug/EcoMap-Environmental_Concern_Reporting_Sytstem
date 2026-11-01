<?php

namespace App\Http\Resources\V1;

use App\Models\RoleAssignment;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin User
 */
class AdminUserResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'name' => $this->name,
            'email' => $this->email,
            'phone' => $this->phone,
            'status' => $this->status->value,
            'is_demo' => $this->is_demo,
            'municipality' => $this->whenLoaded('municipality', fn () => $this->municipality ? ['id' => $this->municipality->id, 'name' => $this->municipality->name] : null),
            'barangay' => $this->whenLoaded('barangay', fn () => $this->barangay ? ['id' => $this->barangay->id, 'name' => $this->barangay->name] : null),
            'roles' => $this->assignments()->map(fn (RoleAssignment $assignment) => [
                'id' => $assignment->id,
                'slug' => $assignment->role->slug->value,
                'label' => $assignment->role->slug->label(),
                'office' => $assignment->office ? ['id' => $assignment->office->id, 'name' => $assignment->office->name, 'municipality_id' => $assignment->office->municipality_id] : null,
                'district_id' => $assignment->district_id,
            ])->values()->all(),
            'last_login_at' => $this->last_login_at?->toIso8601String(),
            'created_at' => $this->created_at?->toIso8601String(),
        ];
    }
}
