<?php

namespace App\Http\Resources\V1;

use App\Enums\RewardRedemptionStatus;
use App\Models\RewardRedemption;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * A redemption as its owner or MENRO sees it. Only the owner gets the
 * claim code; staff get the full name so they can confirm who is
 * collecting.
 *
 * @mixin RewardRedemption
 */
class RewardRedemptionResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        $viewer = $request->user();
        $isOwner = $viewer instanceof User && $viewer->id === $this->user_id;
        $isStaff = $viewer instanceof User && $viewer->can('claim', $this->resource);

        return [
            'id' => $this->id,
            'status' => ['value' => $this->status->value, 'label' => $this->status->label()],
            'points' => $this->points,
            'claim_code' => $this->when($isOwner, $this->claim_code),
            'reward' => $this->whenLoaded('reward', fn () => [
                'id' => $this->reward->id,
                'title' => $this->reward->title,
                'kind' => ['value' => $this->reward->kind->value, 'label' => $this->reward->kind->label()],
                'claim_instructions' => $this->reward->claim_instructions,
            ]),
            'user' => $this->when($isStaff && $this->relationLoaded('user'), fn () => ['id' => $this->user->id, 'name' => $this->user->name]),
            'redeemed_at' => $this->created_at?->toIso8601String(),
            'claimed_at' => $this->claimed_at?->toIso8601String(),
            'claimed_by' => $this->when($isStaff, fn () => $this->claimedBy?->name),
            'cancelled_at' => $this->cancelled_at?->toIso8601String(),
            'cancelled_by_resident' => $this->cancelled_at !== null && $this->cancelled_by_id === $this->user_id,
            'cancellation_reason' => $this->cancellation_reason,
            'permissions' => [
                'can_cancel' => $this->status === RewardRedemptionStatus::Pending && ($isOwner || ($viewer instanceof User && $viewer->can('cancelRedemption', $this->resource))),
            ],
        ];
    }
}
