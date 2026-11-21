<?php

namespace App\Http\Resources\V1;

use App\Models\Reward;
use App\Models\User;
use App\Support\EcoLevel;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin Reward
 */
class RewardResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        $viewer = $request->user();
        $canManage = $viewer instanceof User && $viewer->can('update', $this->resource);
        $held = isset($this->held_count) ? (int) $this->getAttribute('held_count') : null;

        return [
            'id' => $this->id,
            'title' => $this->title,
            'description' => $this->description,
            'kind' => ['value' => $this->kind->value, 'label' => $this->kind->label()],
            'cost' => $this->cost,
            'min_level' => $this->min_level,
            'min_level_name' => EcoLevel::LEVELS[$this->min_level - 1]['name'] ?? null,
            'stock' => $this->stock,
            'remaining' => $this->when($held !== null, fn () => $this->remaining((int) $held)),
            'per_user_limit' => $this->per_user_limit,
            'claim_instructions' => $this->claim_instructions,
            'is_active' => $this->is_active,
            'is_available' => $this->isAvailable(),
            'available_until' => $this->available_until?->toIso8601String(),
            'municipality_id' => $this->municipality_id,
            'municipality' => $this->whenLoaded('municipality', fn () => [
                'id' => $this->municipality->id,
                'name' => $this->municipality->name,
                'timezone' => $this->municipality->timezone,
            ]),
            'held_count' => $this->when($canManage && $held !== null, $held),
            'pending_count' => $this->when($canManage && isset($this->pending_count), fn () => (int) $this->getAttribute('pending_count')),
            'claimed_count' => $this->when($canManage && isset($this->claimed_count), fn () => (int) $this->getAttribute('claimed_count')),
            'created_by' => $this->when($canManage, fn () => $this->createdBy?->name),
            'updated_by' => $this->when($canManage, fn () => $this->updatedBy?->name),
            'created_at' => $this->created_at?->toIso8601String(),
            'updated_at' => $this->updated_at?->toIso8601String(),
            'permissions' => ['can_manage' => $canManage],
        ];
    }
}
