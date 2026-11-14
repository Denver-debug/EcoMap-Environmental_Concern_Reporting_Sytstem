<?php

namespace Database\Factories;

use App\Enums\EcoEventStatus;
use App\Enums\EcoEventType;
use App\Models\EcoEvent;
use App\Models\Municipality;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<EcoEvent>
 */
class EcoEventFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'municipality_id' => Municipality::factory(),
            'title' => fake()->sentence(4),
            'description' => fake()->paragraph(),
            'type' => EcoEventType::CoastalCleanUp,
            'location_name' => fake()->streetName(),
            'latitude' => 12.97,
            'longitude' => 121.48,
            'starts_at' => now()->addDays(3),
            'ends_at' => now()->addDays(3)->addHours(3),
            'points' => 30,
        ];
    }

    public function forMunicipality(Municipality $municipality): static
    {
        return $this->state(fn (array $attributes) => ['municipality_id' => $municipality->id]);
    }

    public function published(): static
    {
        return $this->afterMaking(fn (EcoEvent $event) => $event->forceFill([
            'status' => EcoEventStatus::Published,
            'published_at' => now()->subDay(),
        ]));
    }

    /**
     * A published event that is under way, so check-in is open.
     */
    public function ongoing(): static
    {
        return $this->state(fn (array $attributes) => [
            'starts_at' => now()->subHour(),
            'ends_at' => now()->addHours(2),
        ])->published();
    }

    /**
     * A published event whose check-in window has closed.
     */
    public function finished(): static
    {
        return $this->state(fn (array $attributes) => [
            'starts_at' => now()->subDays(2),
            'ends_at' => now()->subDays(2)->addHours(3),
        ])->published();
    }
}
