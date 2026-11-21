<?php

namespace Database\Factories;

use App\Enums\GalleryAuthorType;
use App\Enums\GalleryPostKind;
use App\Enums\GalleryPostStatus;
use App\Models\Challenge;
use App\Models\GalleryPost;
use App\Models\Municipality;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * Gallery posts without files; tests that need media upload through the API.
 *
 * @extends Factory<GalleryPost>
 */
class GalleryPostFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'municipality_id' => Municipality::factory(),
            'user_id' => User::factory(),
            'kind' => GalleryPostKind::CleanUp,
            'author_type' => GalleryAuthorType::Resident,
            'title' => fake()->sentence(4),
            'caption' => fake()->sentence(),
        ];
    }

    public function by(User $author): static
    {
        return $this->state(fn (array $attributes) => [
            'user_id' => $author->id,
            'municipality_id' => $author->municipality_id ?? $attributes['municipality_id'],
            'barangay_id' => $author->barangay_id,
        ]);
    }

    public function approved(): static
    {
        return $this->afterMaking(fn (GalleryPost $post) => $post->forceFill([
            'status' => GalleryPostStatus::Approved,
            'reviewed_at' => now(),
            'published_at' => now(),
        ]));
    }

    public function entryFor(Challenge $challenge): static
    {
        return $this->state(fn (array $attributes) => [
            'kind' => GalleryPostKind::ContestEntry,
            'challenge_id' => $challenge->id,
        ]);
    }
}
