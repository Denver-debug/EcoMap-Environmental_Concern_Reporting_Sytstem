<?php

namespace App\Http\Resources\V1;

use App\Models\EcoPointTransaction;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin EcoPointTransaction
 */
class PointTransactionResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'points' => $this->points,
            'type' => $this->type->value,
            'type_label' => $this->type->label(),
            'reason' => $this->reason,
            'concern' => $this->whenLoaded('concern', fn () => $this->concern ? [
                'id' => $this->concern->id,
                'reference' => $this->concern->reference,
            ] : null),
            'challenge' => $this->whenLoaded('challenge', fn () => $this->challenge ? [
                'id' => $this->challenge->id,
                'title' => $this->challenge->title,
            ] : null),
            'event' => $this->whenLoaded('ecoEvent', fn () => $this->ecoEvent ? [
                'id' => $this->ecoEvent->id,
                'title' => $this->ecoEvent->title,
            ] : null),
            'gallery_post' => $this->whenLoaded('galleryPost', fn () => $this->galleryPost ? [
                'id' => $this->galleryPost->id,
                'title' => $this->galleryPost->title,
            ] : null),
            'created_at' => $this->created_at->toIso8601String(),
        ];
    }
}
