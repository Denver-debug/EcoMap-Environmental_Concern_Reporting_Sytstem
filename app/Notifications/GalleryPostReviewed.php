<?php

namespace App\Notifications;

use App\Models\GalleryPost;

/**
 * Tells the author what MENRO decided: approved (with any EcoPoints),
 * not approved, removed, or featured.
 */
class GalleryPostReviewed extends GalleryPostNotification
{
    /**
     * @param  'approved'|'rejected'|'removed'|'featured'  $outcome
     */
    public function __construct(GalleryPost $post, public readonly string $outcome, public readonly int $points = 0)
    {
        parent::__construct($post);
    }

    protected function kind(): string
    {
        return 'gallery.'.$this->outcome;
    }

    protected function title(): string
    {
        return match ($this->outcome) {
            'approved' => 'Your post is in the gallery · '.$this->post->title,
            'rejected' => 'Your post was not approved · '.$this->post->title,
            'removed' => 'Your post was removed · '.$this->post->title,
            default => 'MENRO featured your post · '.$this->post->title,
        };
    }

    protected function body(): string
    {
        return match ($this->outcome) {
            'approved' => $this->points > 0
                ? sprintf('Thank you for caring for your community. You earned %d EcoPoints.', $this->points)
                : 'Thank you for caring for your community. Everyone can see it now.',
            'rejected', 'removed' => $this->post->review_note ?? 'MENRO did not give a reason.',
            default => 'It now appears at the top of the gallery.',
        };
    }
}
