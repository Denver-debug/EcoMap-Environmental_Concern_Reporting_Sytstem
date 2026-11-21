<?php

namespace App\Policies\V1;

use App\Enums\GalleryAuthorType;
use App\Models\GalleryPost;
use App\Models\User;
use App\Permissions\V1\Abilities;
use App\Services\Jurisdiction;

class GalleryPostPolicy
{
    public function __construct(private readonly Jurisdiction $jurisdiction) {}

    /**
     * Published posts are visible to everyone signed in. Authors always see
     * their own, and MENRO personnel of the municipality see every post so
     * they can review it.
     */
    public function view(User $user, GalleryPost $post): bool
    {
        return $post->isPublished()
            || $post->user_id === $user->id
            || $this->jurisdiction->worksInMunicipality($user, $post->municipality_id);
    }

    /**
     * Posting on behalf of someone: residents post as themselves, barangay
     * officials for a barangay they represent, MENRO personnel for a
     * municipality they work in.
     */
    public function postAs(User $user, GalleryAuthorType $as, ?int $municipalityId, ?int $barangayId): bool
    {
        return match ($as) {
            GalleryAuthorType::Resident => $user->municipality_id !== null,
            GalleryAuthorType::Barangay => $user->representsBarangay($barangayId),
            GalleryAuthorType::Menro => $this->jurisdiction->worksInMunicipality($user, $municipalityId),
        };
    }

    /**
     * Authors may delete their own posts, except winning contest entries,
     * which stay in the record of results.
     */
    public function delete(User $user, GalleryPost $post): bool
    {
        return $post->user_id === $user->id && $post->contest_rank === null;
    }

    public function cheer(User $user, GalleryPost $post): bool
    {
        return $post->isPublished() && $post->user_id !== $user->id;
    }

    /**
     * The moderation queue: MENRO administrators and staff.
     */
    public function viewAny(User $user): bool
    {
        return Abilities::holds($user, Abilities::AccessMenro);
    }

    /**
     * Approving pays EcoPoints, so review is for the municipality's MENRO
     * administrators (and system administrators), as with verification.
     */
    public function review(User $user, GalleryPost $post): bool
    {
        return $this->jurisdiction->managesMunicipality($user, $post->municipality_id);
    }
}
