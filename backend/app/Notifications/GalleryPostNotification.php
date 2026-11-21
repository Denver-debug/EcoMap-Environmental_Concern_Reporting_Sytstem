<?php

namespace App\Notifications;

use App\Models\GalleryPost;
use Illuminate\Notifications\Notification;

/**
 * Shared shape for gallery notifications stored in the database channel.
 * The SPA renders title, body, and link without knowing each type.
 */
abstract class GalleryPostNotification extends Notification
{
    public function __construct(public readonly GalleryPost $post) {}

    /**
     * @return list<string>
     */
    public function via(object $notifiable): array
    {
        return ['database'];
    }

    abstract protected function kind(): string;

    abstract protected function title(): string;

    abstract protected function body(): string;

    protected function link(): string
    {
        return '/app/gallery/'.$this->post->id;
    }

    /**
     * @return array<string, mixed>
     */
    public function toArray(object $notifiable): array
    {
        return [
            'kind' => $this->kind(),
            'title' => $this->title(),
            'body' => $this->body(),
            'link' => $this->link(),
            'gallery_post_id' => $this->post->id,
        ];
    }
}
