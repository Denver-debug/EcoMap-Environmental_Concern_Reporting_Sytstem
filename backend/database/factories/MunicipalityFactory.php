<?php

namespace Database\Factories;

use App\Models\District;
use App\Models\Municipality;
use App\Models\Province;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

/**
 * @extends Factory<Municipality>
 */
class MunicipalityFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        $name = fake()->unique()->city();

        return [
            'province_id' => Province::factory(),
            'name' => $name,
            'slug' => Str::slug($name).'-'.Str::lower(Str::random(4)),
            'timezone' => 'Asia/Manila',
            'center_lat' => 12.9726,
            'center_lng' => 121.4776,
            'default_zoom' => 13,
            'is_active' => true,
            'onboarded_at' => now(),
        ];
    }

    public function inactive(): static
    {
        return $this->state(fn (array $attributes) => [
            'is_active' => false,
            'onboarded_at' => null,
        ]);
    }

    public function inDistrict(District $district): static
    {
        return $this->state(fn (array $attributes) => [
            'province_id' => $district->province_id,
            'district_id' => $district->id,
        ]);
    }

    public function centeredAt(float $latitude, float $longitude): static
    {
        return $this->state(fn (array $attributes) => [
            'center_lat' => $latitude,
            'center_lng' => $longitude,
        ]);
    }
}
