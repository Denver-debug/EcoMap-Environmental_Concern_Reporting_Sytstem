<?php

namespace Database\Factories;

use App\Enums\RewardKind;
use App\Models\Municipality;
use App\Models\Reward;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Reward>
 */
class RewardFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'municipality_id' => Municipality::factory(),
            'title' => 'Reusable eco-bag',
            'description' => fake()->sentence(),
            'kind' => RewardKind::EcoGoods,
            'cost' => 100,
            'min_level' => 1,
            'stock' => null,
            'per_user_limit' => 1,
            'claim_instructions' => 'Collect at the MENRO office, Monday to Friday, 8 AM to 5 PM.',
            'is_active' => true,
        ];
    }

    public function forMunicipality(Municipality $municipality): static
    {
        return $this->state(fn (array $attributes) => ['municipality_id' => $municipality->id]);
    }
}
