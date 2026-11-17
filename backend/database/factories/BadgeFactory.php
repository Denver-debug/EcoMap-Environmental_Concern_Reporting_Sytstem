<?php

namespace Database\Factories;

use App\Enums\BadgeCriteria;
use App\Models\Badge;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

/**
 * @extends Factory<Badge>
 */
class BadgeFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        $name = Str::title(fake()->unique()->word().' '.fake()->word());

        return [
            'name' => $name,
            'slug' => Str::slug($name),
            'description' => fake()->sentence(),
            'icon' => 'award',
            'criteria_type' => BadgeCriteria::VerifiedReports,
            'threshold' => 1,
            'is_active' => true,
        ];
    }

    public function criteria(BadgeCriteria $criteria, int $threshold): static
    {
        return $this->state(fn (array $attributes) => [
            'criteria_type' => $criteria,
            'threshold' => $threshold,
        ]);
    }
}
