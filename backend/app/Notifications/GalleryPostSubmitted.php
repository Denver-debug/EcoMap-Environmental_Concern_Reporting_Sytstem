<?php

namespace App\Notifications;

/**
 * Tells MENRO administrators a gallery post is waiting for review.
 */
class GalleryPostSubmitted extends GalleryPostNotification
{
    protected function kind(): string
    {
        return 'gallery.submitted';
    }

    protected function title(): string
    {
        return 'New gallery post · '.$this->post->title;
    }

    protected function body(): string
    {
        $this->post->loadMissing('barangay:id,name');

        return sprintf(
            'A %s%s is waiting for review.',
            $this->post->isContestEntry() ? 'photo contest entry' : 'clean-up post',
            $this->post->barangay ? ' from '.$this->post->barangay->name : '',
        );
    }

    protected function link(): string
    {
        return '/menro/gallery';
    }
}
