<?php

namespace App\Http\Resources\V1;

use App\Enums\GalleryAuthorType;
use App\Models\Badge;
use App\Models\GalleryMedia;
use App\Models\GalleryPost;
use App\Models\User;
use App\Support\EcoLevel;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * A gallery post as the viewer may see it. Authors appear by public
 * display name only (first name and last initial), with their eco level
 * and most recent badges; files load through the authorized media
 * endpoint and storage paths are never exposed.
 *
 * @mixin GalleryPost
 */
class GalleryPostResource extends JsonResource
{
    /**
     * Relations every list and detail view loads.
     *
     * @var list<string>
     */
    public const RELATIONS = ['municipality:id,name', 'municipality.office:id,municipality_id,name', 'barangay:id,name', 'challenge:id,title,type,status', 'media'];

    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        $viewer = $request->user();
        $isAuthor = $viewer instanceof User && $viewer->id === $this->user_id;
        $canReview = $viewer instanceof User && $viewer->can('review', $this->resource);

        return [
            'id' => $this->id,
            'kind' => ['value' => $this->kind->value, 'label' => $this->kind->label()],
            'status' => ['value' => $this->status->value, 'label' => $this->status->label()],
            'title' => $this->title,
            'caption' => $this->caption,
            'location_name' => $this->location_name,
            'municipality' => $this->whenLoaded('municipality', fn () => ['id' => $this->municipality->id, 'name' => $this->municipality->name]),
            'barangay' => $this->whenLoaded('barangay', fn () => $this->barangay ? ['id' => $this->barangay->id, 'name' => $this->barangay->name] : null),
            'author' => $this->author($isAuthor),
            'media' => $this->whenLoaded('media', fn () => $this->media->map(fn (GalleryMedia $media) => [
                'id' => $media->id,
                'type' => $media->type,
                'role' => $media->role,
                'url' => route('api.gallery.media.show', $media, absolute: false),
                'thumbnail_url' => $media->isVideo() && $media->poster_path === null ? null : route('api.gallery.media.show', ['media' => $media, 'size' => 'thumb'], absolute: false),
                'mime_type' => $media->mime_type,
                'width' => $media->width,
                'height' => $media->height,
            ])->values()),
            'has_before_after' => $this->whenLoaded('media', fn () => $this->media->contains('role', 'before') && $this->media->contains('role', 'after')),
            'has_video' => $this->whenLoaded('media', fn () => $this->media->contains(fn (GalleryMedia $media) => $media->isVideo())),
            'cheers_count' => (int) ($this->cheers_count ?? 0),
            'cheered' => (bool) ($this->cheered ?? false),
            'challenge' => $this->whenLoaded('challenge', fn () => $this->challenge ? ['id' => $this->challenge->id, 'title' => $this->challenge->title] : null),
            'contest_rank' => $this->contest_rank,
            'featured' => $this->featured_at !== null,
            'featured_at' => $this->featured_at?->toIso8601String(),
            // Why MENRO did not approve or removed it: for the author and reviewers.
            'review_note' => $this->when($isAuthor || $canReview, $this->review_note),
            'reviewed_at' => $this->when($isAuthor || $canReview, fn () => $this->reviewed_at?->toIso8601String()),
            'published_at' => $this->published_at?->toIso8601String(),
            'created_at' => $this->created_at?->toIso8601String(),
            'is_demo' => $this->is_demo,
            'permissions' => [
                'can_delete' => $viewer instanceof User && $viewer->can('delete', $this->resource),
                'can_cheer' => $viewer instanceof User && $viewer->can('cheer', $this->resource),
                'can_review' => $canReview,
            ],
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function author(bool $isAuthor): array
    {
        $user = $this->relationLoaded('user') ? $this->user : null;
        $name = $user?->publicName() ?? 'Resident';

        $display = match ($this->author_type) {
            GalleryAuthorType::Resident => $name,
            GalleryAuthorType::Barangay => $this->relationLoaded('barangay') && $this->barangay ? 'Barangay '.$this->barangay->name : 'Barangay',
            GalleryAuthorType::Menro => $this->relationLoaded('municipality') ? ($this->municipality->office->name ?? 'MENRO '.$this->municipality->name) : 'MENRO',
        };

        return [
            'type' => ['value' => $this->author_type->value, 'label' => $this->author_type->label()],
            'name' => $display,
            // Who posted for a barangay or office, by public name.
            'posted_by' => $this->author_type === GalleryAuthorType::Resident ? null : $name,
            'is_me' => $isAuthor,
            // A sum over no entries is NULL: a new author is a Seedling.
            'level' => $user !== null && $this->author_type !== GalleryAuthorType::Menro && array_key_exists('earned_points', $user->getAttributes())
                ? EcoLevel::for((int) $user->getAttribute('earned_points'))
                : null,
            'badges' => $user !== null && $this->author_type !== GalleryAuthorType::Menro && $user->relationLoaded('badges')
                ? $user->badges
                    ->sortByDesc(fn (Badge $badge) => (string) $badge->getRelationValue('pivot')?->getAttribute('earned_at'))
                    ->take(3)
                    ->map(fn (Badge $badge) => ['id' => $badge->id, 'name' => $badge->name, 'icon' => $badge->icon])
                    ->values()
                    ->all()
                : [],
        ];
    }
}
