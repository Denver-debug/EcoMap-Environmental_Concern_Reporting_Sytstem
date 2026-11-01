<?php

namespace App\Http\Resources\V1;

use App\Models\Badge;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin Badge
 */
class BadgeResource extends JsonResource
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
            'description' => $this->description,
            'icon' => $this->icon,
            'criteria_type' => $this->criteria_type->value,
            'criteria_label' => $this->criteria_type->label(),
            'threshold' => $this->threshold,
            'is_active' => $this->is_active,
            'earned_count' => $this->whenCounted('users'),
        ];
    }
}
