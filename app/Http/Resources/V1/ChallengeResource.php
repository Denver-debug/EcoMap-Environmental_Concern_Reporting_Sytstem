<?php

namespace App\Http\Resources\V1;

use App\Enums\ChallengeStatus;
use App\Models\Barangay;
use App\Models\Challenge;
use App\Models\ChallengeParticipation;
use App\Models\ChallengeWinner;
use App\Models\ConcernCategory;
use App\Models\GalleryMedia;
use App\Models\User;
use App\Services\Challenges\ContestService;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin Challenge
 */
class ChallengeResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        $viewer = $request->user();
        $canManage = $viewer instanceof User && $viewer->can('update', $this->resource);

        return [
            'id' => $this->id,
            'title' => $this->title,
            'description' => $this->description,
            'instructions' => $this->instructions,
            'type' => ['value' => $this->type->value, 'label' => $this->type->label()],
            'scope' => ['value' => $this->scope->value, 'label' => $this->scope->label()],
            'entrant_type' => ['value' => $this->entrant_type->value, 'label' => $this->entrant_type->label()],
            'municipality' => $this->whenLoaded('municipality', fn () => $this->municipality ? [
                'id' => $this->municipality->id,
                'name' => $this->municipality->name,
                'timezone' => $this->municipality->timezone,
            ] : null),
            'municipality_id' => $this->municipality_id,
            'barangays' => $this->whenLoaded('barangays', fn () => $this->barangays->map(fn (Barangay $barangay) => ['id' => $barangay->id, 'name' => $barangay->name])->values()),
            'categories' => $this->whenLoaded('categories', fn () => $this->categories->map(fn (ConcernCategory $category) => ['id' => $category->id, 'name' => $category->name])->values()),
            'status' => StatusPresenter::challenge($this->status),
            'starts_at' => $this->starts_at->toIso8601String(),
            'ends_at' => $this->ends_at->toIso8601String(),
            'requires_enrollment' => $this->requires_enrollment,
            'metric' => ['value' => $this->metric->value, 'label' => $this->metric->label()],
            'target_value' => $this->target_value,
            'scoring_method' => ['value' => $this->scoring_method->value, 'label' => $this->scoring_method->label()],
            'reward_points' => $this->reward_points,
            'reward_badge' => $this->whenLoaded('rewardBadge', fn () => $this->rewardBadge ? [
                'id' => $this->rewardBadge->id,
                'name' => $this->rewardBadge->name,
                'icon' => $this->rewardBadge->icon,
            ] : null),
            'max_rewarded_participants' => $this->max_rewarded_participants,
            'per_user_daily_cap' => $this->per_user_daily_cap,
            'entry_limit' => $this->isContest() ? $this->entryLimit() : null,
            'winner_limit' => $this->isContest() ? ContestService::winnerLimit($this->resource) : null,
            'rules_version' => $this->rules_version,
            'is_mission' => $this->isMission(),
            'is_contest' => $this->isContest(),
            'winners' => $this->whenLoaded('winners', fn () => $this->winners->map(fn (ChallengeWinner $winner) => self::presentWinner($winner))->values()),
            'is_demo' => $this->is_demo,
            'published_at' => $this->published_at?->toIso8601String(),
            'paused_at' => $this->paused_at?->toIso8601String(),
            'completed_at' => $this->completed_at?->toIso8601String(),
            'archived_at' => $this->archived_at?->toIso8601String(),
            'participants_count' => $this->whenCounted('participations'),
            'completed_count' => $this->when(isset($this->completed_count), fn () => (int) $this->getAttribute('completed_count')),
            'rewarded_count' => $this->when(isset($this->rewarded_count), fn () => (int) $this->getAttribute('rewarded_count')),
            'my_participation' => $this->when(
                $this->relationLoaded('participations') && $viewer instanceof User,
                fn () => $this->presentParticipation($this->participations->firstWhere('user_id', $viewer?->id)),
            ),
            'created_by' => $this->when($canManage, fn () => $this->createdBy?->name),
            'updated_by' => $this->when($canManage, fn () => $this->updatedBy?->name),
            'created_at' => $this->created_at?->toIso8601String(),
            'updated_at' => $this->updated_at?->toIso8601String(),
            'permissions' => [
                'can_manage' => $canManage,
                'rules_editable' => $canManage && $this->status->rulesEditable(),
                'actions' => $canManage ? $this->availableActions() : [],
                // Judged contests: once ended, until the winners are announced.
                'can_announce_winners' => $canManage && $this->isContest() && $this->status === ChallengeStatus::Completed
                    && $this->relationLoaded('winners') && $this->winners->isEmpty(),
            ],
        ];
    }

    /**
     * Relations a challenge's winners are shown with.
     *
     * @var list<string>
     */
    public const WINNER_RELATIONS = ['winners.post.media', 'winners.user:id,name', 'winners.barangay:id,name'];

    /**
     * A podium place: the winning photo (while it is in the gallery) and
     * who won, by public display name or barangay.
     *
     * @return array<string, mixed>
     */
    public static function presentWinner(ChallengeWinner $winner): array
    {
        $post = $winner->post !== null && $winner->post->isPublished() ? $winner->post : null;
        $cover = $post?->media->first(fn (GalleryMedia $media) => ! $media->isVideo() || $media->poster_path !== null);

        return [
            'rank' => $winner->rank,
            'name' => $winner->barangay !== null ? 'Barangay '.$winner->barangay->name : ($winner->user?->publicName() ?? 'Resident'),
            'barangay' => $winner->barangay ? ['id' => $winner->barangay->id, 'name' => $winner->barangay->name] : null,
            'post' => $post ? [
                'id' => $post->id,
                'title' => $post->title,
                'thumbnail_url' => $cover ? route('api.gallery.media.show', ['media' => $cover, 'size' => 'thumb'], absolute: false) : null,
            ] : null,
            'awarded_at' => $winner->awarded_at->toIso8601String(),
        ];
    }

    /**
     * @return array<string, mixed>|null
     */
    private function presentParticipation(?ChallengeParticipation $participation): ?array
    {
        if ($participation === null) {
            return null;
        }

        return [
            'id' => $participation->id,
            'progress' => $participation->progress,
            'enrolled_at' => $participation->enrolled_at->toIso8601String(),
            'completed_at' => $participation->completed_at?->toIso8601String(),
            'rewarded_at' => $participation->rewarded_at?->toIso8601String(),
            'final_rank' => $participation->final_rank,
        ];
    }

    /**
     * @return list<string>
     */
    private function availableActions(): array
    {
        return match ($this->status->value) {
            'draft' => ['publish', 'archive'],
            'scheduled' => ['start', 'unpublish'],
            'active' => ['pause', 'complete'],
            'paused' => ['resume', 'complete'],
            'completed' => ['archive'],
            default => [],
        };
    }
}
