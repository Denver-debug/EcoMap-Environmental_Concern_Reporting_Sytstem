<?php

namespace Database\Factories;

use App\Models\Pet;
use App\Models\User;
use App\Support\PetCatalog;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Pet>
 */
class PetFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'user_id' => User::factory(),
            'name' => fake()->randomElement(['Bantay', 'Mingming', 'Choco', 'Tisoy', 'Luna']),
            'species' => fake()->randomElement(PetCatalog::SPECIES),
            'coat' => fake()->randomElement(array_keys(PetCatalog::COATS)),
            'fullness' => 50,
            'happiness' => 50,
            'stats_at' => now(),
        ];
    }

    public function ownedBy(User $owner): static
    {
        return $this->state(fn (array $attributes) => ['user_id' => $owner->id]);
    }

    /**
     * At a later life stage with the growth it took to get there.
     */
    public function atStage(int $stage): static
    {
        return $this->state(fn (array $attributes) => [
            'stage' => $stage,
            'growth' => PetCatalog::stage($stage)['min_growth'] ?? 0,
        ]);
    }
}
