<?php

namespace Database\Factories;

use App\Models\MenroOffice;
use App\Models\Municipality;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<MenroOffice>
 */
class MenroOfficeFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'municipality_id' => Municipality::factory(),
            'name' => 'MENRO '.fake()->unique()->city(),
            'email' => fake()->unique()->safeEmail(),
            'phone' => fake()->numerify('09#########'),
            'is_active' => true,
        ];
    }
}
