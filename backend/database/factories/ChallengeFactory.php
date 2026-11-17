<?php

namespace Database\Factories;

use App\Enums\ChallengeMetric;
use App\Enums\ChallengeScope;
use App\Enums\ChallengeStatus;
use App\Enums\ChallengeType;
use App\Enums\ScoringMethod;
use App\Models\Challenge;
use App\Models\Municipality;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Challenge>
 */
class ChallengeFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'title' => fake()->sentence(4),
            'description' => fake()->paragraph(),
            'instructions' => fake()->sentence(),
            'type' => ChallengeType::VerifiedReporting,
            'scope' => ChallengeScope::Municipality,
            'municipality_id' => Municipality::factory(),
            'starts_at' => now()->addDay(),
            'ends_at' => now()->addDays(14),
            'requires_enrollment' => false,
            'metric' => ChallengeMetric::VerifiedReports,
            'target_value' => 3,
            'scoring_method' => ScoringMethod::GoalCompletion,
            'reward_points' => 50,
        ];
    }

    public function forMunicipality(Municipality $municipality): static
    {
        return $this->state(fn (array $attributes) => [
            'scope' => ChallengeScope::Municipality,
            'municipality_id' => $municipality->id,
        ]);
    }

    public function platform(): static
    {
        return $this->state(fn (array $attributes) => [
            'scope' => ChallengeScope::Platform,
            'municipality_id' => null,
        ]);
    }

    public function status(ChallengeStatus $status): static
    {
        return $this->afterMaking(fn (Challenge $challenge) => $challenge->forceFill(['status' => $status]));
    }

    /**
     * A challenge that is live right now.
     */
    public function active(): static
    {
        return $this->state(fn (array $attributes) => [
            'starts_at' => now()->subDay(),
            'ends_at' => now()->addDays(7),
        ])->afterMaking(fn (Challenge $challenge) => $challenge->forceFill([
            'status' => ChallengeStatus::Active,
            'published_at' => now()->subDay(),
        ]));
    }
}
