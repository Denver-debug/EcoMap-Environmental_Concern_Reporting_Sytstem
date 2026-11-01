<?php

namespace App\Http\Resources\V1;

use App\Models\ConcernEvidence;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * Evidence metadata. Files are served only through the authorized evidence
 * endpoint; storage paths are never exposed.
 *
 * @mixin ConcernEvidence
 */
class EvidenceResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'purpose' => $this->purpose->value,
            'purpose_label' => $this->purpose->label(),
            'url' => self::urlFor($this->resource),
            'thumbnail_url' => self::thumbnailUrlFor($this->resource),
            'mime_type' => $this->mime_type,
            'size_bytes' => $this->size_bytes,
            'width' => $this->width,
            'height' => $this->height,
            'response_id' => $this->concern_response_id,
            'resolution_id' => $this->resolution_id,
            'created_at' => $this->created_at?->toIso8601String(),
        ];
    }

    /**
     * Relative URL so the SPA loads files through its own origin.
     */
    public static function urlFor(ConcernEvidence $evidence): string
    {
        return route('api.evidence.show', $evidence, absolute: false);
    }

    /**
     * Small JPEG preview for lists and galleries.
     */
    public static function thumbnailUrlFor(ConcernEvidence $evidence): string
    {
        return route('api.evidence.show', ['evidence' => $evidence, 'size' => 'thumb'], absolute: false);
    }
}
