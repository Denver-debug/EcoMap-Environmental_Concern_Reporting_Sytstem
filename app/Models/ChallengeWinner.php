<?php

namespace App\Models;

use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * A place on a challenge's podium: a winning photo contest entry (with its
 * author, and its barangay for barangay contests), or one of the leading
 * barangays of a barangay challenge. Written once, when results are final.
 *
 * @property int $id
 * @property int $challenge_id
 * @property int $rank
 * @property int|null $gallery_post_id
 * @property int|null $user_id
 * @property int|null $barangay_id
 * @property int|null $awarded_by_id
 * @property CarbonImmutable $awarded_at
 * @property CarbonImmutable|null $created_at
 * @property CarbonImmutable|null $updated_at
 * @property-read Challenge $challenge
 * @property-read GalleryPost|null $post
 * @property-read User|null $user
 * @property-read Barangay|null $barangay
 */
#[Fillable(['challenge_id', 'rank', 'gallery_post_id', 'user_id', 'barangay_id', 'awarded_by_id', 'awarded_at'])]
class ChallengeWinner extends Model
{
    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'rank' => 'integer',
            'awarded_at' => 'datetime',
        ];
    }

    /**
     * @return BelongsTo<Challenge, $this>
     */
    public function challenge(): BelongsTo
    {
        return $this->belongsTo(Challenge::class);
    }

    /**
     * @return BelongsTo<GalleryPost, $this>
     */
    public function post(): BelongsTo
    {
        return $this->belongsTo(GalleryPost::class, 'gallery_post_id');
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /**
     * @return BelongsTo<Barangay, $this>
     */
    public function barangay(): BelongsTo
    {
        return $this->belongsTo(Barangay::class);
    }
}
