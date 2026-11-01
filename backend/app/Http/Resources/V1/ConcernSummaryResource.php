<?php

namespace App\Http\Resources\V1;

use App\Enums\EvidencePurpose;
use App\Models\ConcernEvidence;
use App\Models\EnvironmentalConcern;
use App\Models\User;
use App\Services\Jurisdiction;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * Report row for lists. Personnel fields (reporter, assignee) are included
 * only for MENRO personnel who handle the report.
 *
 * @mixin EnvironmentalConcern
 */
class ConcernSummaryResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        $personnel = $this->viewerIsPersonnel($request);

        return [
            'id' => $this->id,
            'reference' => $this->reference,
            'status' => StatusPresenter::concern($this->status),
            'priority' => $this->priority->value,
            'category' => $this->whenLoaded('category', fn () => [
                'id' => $this->category->id,
                'name' => $this->category->name,
                'slug' => $this->category->slug,
                'icon' => $this->category->icon,
            ]),
            'municipality' => $this->whenLoaded('municipality', fn () => [
                'id' => $this->municipality->id,
                'name' => $this->municipality->name,
            ]),
            'barangay' => $this->whenLoaded('barangay', fn () => $this->barangay ? [
                'id' => $this->barangay->id,
                'name' => $this->barangay->name,
            ] : null),
            'location_description' => $this->location_description,
            'latitude' => (float) $this->latitude,
            'longitude' => (float) $this->longitude,
            'submitted_at' => $this->submitted_at->toIso8601String(),
            'verified_at' => $this->verified_at?->toIso8601String(),
            'resolved_at' => $this->resolved_at?->toIso8601String(),
            'updated_at' => $this->updated_at?->toIso8601String(),
            'is_demo' => $this->is_demo,
            'cover_photo_url' => $this->whenLoaded('evidence', fn () => ($cover = $this->coverPhoto()) ? EvidenceResource::urlFor($cover) : null),
            'cover_thumbnail_url' => $this->whenLoaded('evidence', fn () => ($cover = $this->coverPhoto()) ? EvidenceResource::thumbnailUrlFor($cover) : null),
            'reporter' => $this->when($personnel && $this->relationLoaded('reporter'), fn () => [
                'id' => $this->reporter->id,
                'name' => $this->reporter->name,
            ]),
            'assignee' => $this->when($personnel && $this->relationLoaded('assignee'), fn () => $this->assignee ? [
                'id' => $this->assignee->id,
                'name' => $this->assignee->name,
            ] : null),
        ];
    }

    protected function viewerIsPersonnel(Request $request): bool
    {
        $user = $request->user();

        if (! $user instanceof User) {
            return false;
        }

        $jurisdiction = app(Jurisdiction::class);

        return $jurisdiction->managesMunicipality($user, $this->municipality_id)
            || ($this->assigned_to_id === $user->id && $jurisdiction->worksInMunicipality($user, $this->municipality_id));
    }

    private function coverPhoto(): ?ConcernEvidence
    {
        return $this->evidence->first(fn (ConcernEvidence $evidence) => $evidence->purpose === EvidencePurpose::Report);
    }
}
