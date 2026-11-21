<?php

namespace App\Models;

use App\Enums\GalleryAuthorType;
use App\Enums\GalleryPostKind;
use App\Enums\GalleryPostStatus;
use Carbon\CarbonImmutable;
use Database\Factories\GalleryPostFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Scope;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * A photo or video post in the gallery: a place someone helped clean, or a
 * photo contest entry. Resident and barangay posts appear once MENRO
 * approves them; MENRO's own posts are published directly.
 *
 * @property int $id
 * @property int $municipality_id
 * @property int|null $barangay_id
 * @property int $user_id
 * @property int|null $challenge_id
 * @property GalleryPostKind $kind
 * @property GalleryAuthorType $author_type
 * @property GalleryPostStatus $status
 * @property string $title
 * @property string|null $caption
 * @property string|null $location_name
 * @property string|null $review_note
 * @property int|null $reviewed_by_id
 * @property CarbonImmutable|null $reviewed_at
 * @property CarbonImmutable|null $published_at
 * @property CarbonImmutable|null $featured_at
 * @property int|null $contest_rank
 * @property bool $is_demo
 * @property CarbonImmutable|null $created_at
 * @property CarbonImmutable|null $updated_at
 * @property-read Municipality $municipality
 * @property-read Barangay|null $barangay
 * @property-read User $user
 * @property-read Challenge|null $challenge
 * @property-read User|null $reviewedBy
 * @property-read Collection<int, GalleryMedia> $media
 * @property-read Collection<int, User> $cheeredBy
 */
#[Fillable(['municipality_id', 'barangay_id', 'user_id', 'challenge_id', 'kind', 'author_type', 'title', 'caption', 'location_name'])]
class GalleryPost extends Model
{
    /** @use HasFactory<GalleryPostFactory> */
    use HasFactory;

    /**
     * @var array<string, mixed>
     */
    protected $attributes = [
        'status' => 'pending',
        'author_type' => 'resident',
        'is_demo' => false,
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'kind' => GalleryPostKind::class,
            'author_type' => GalleryAuthorType::class,
            'status' => GalleryPostStatus::class,
            'reviewed_at' => 'datetime',
            'published_at' => 'datetime',
            'featured_at' => 'datetime',
            'contest_rank' => 'integer',
            'is_demo' => 'boolean',
        ];
    }

    /**
     * Posts everyone in the gallery may see.
     *
     * @param  Builder<self>  $query
     */
    #[Scope]
    protected function published(Builder $query): void
    {
        $query->where('status', GalleryPostStatus::Approved);
    }

    /**
     * @return BelongsTo<Municipality, $this>
     */
    public function municipality(): BelongsTo
    {
        return $this->belongsTo(Municipality::class);
    }

    /**
     * @return BelongsTo<Barangay, $this>
     */
    public function barangay(): BelongsTo
    {
        return $this->belongsTo(Barangay::class);
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /**
     * @return BelongsTo<Challenge, $this>
     */
    public function challenge(): BelongsTo
    {
        return $this->belongsTo(Challenge::class);
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function reviewedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'reviewed_by_id');
    }

    /**
     * @return HasMany<GalleryMedia, $this>
     */
    public function media(): HasMany
    {
        return $this->hasMany(GalleryMedia::class)->orderBy('position')->orderBy('id');
    }

    /**
     * @return BelongsToMany<User, $this>
     */
    public function cheeredBy(): BelongsToMany
    {
        return $this->belongsToMany(User::class, 'gallery_post_cheers')->withPivot('created_at');
    }

    public function isPublished(): bool
    {
        return $this->status === GalleryPostStatus::Approved;
    }

    public function isContestEntry(): bool
    {
        return $this->kind === GalleryPostKind::ContestEntry;
    }

    /**
     * Whether approving it pays the clean-up point rule and counts toward
     * clean-up missions: resident and barangay clean-ups, never MENRO's own.
     */
    public function earnsRewards(): bool
    {
        return $this->kind === GalleryPostKind::CleanUp && $this->author_type !== GalleryAuthorType::Menro;
    }
}
