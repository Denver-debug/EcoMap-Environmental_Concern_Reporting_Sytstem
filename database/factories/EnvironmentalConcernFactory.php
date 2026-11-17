<?php

namespace Database\Factories;

use App\Enums\ConcernStatus;
use App\Enums\LocationSource;
use App\Models\Barangay;
use App\Models\ConcernCategory;
use App\Models\EnvironmentalConcern;
use App\Models\Municipality;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<EnvironmentalConcern>
 */
class EnvironmentalConcernFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'municipality_id' => Municipality::factory(),
            'reporter_id' => User::factory(),
            'concern_category_id' => ConcernCategory::factory(),
            'description' => fake()->paragraph(),
            'location_description' => fake()->streetName(),
            'latitude' => fake()->randomFloat(7, 12.95, 12.99),
            'longitude' => fake()->randomFloat(7, 121.45, 121.49),
            'location_source' => LocationSource::Manual,
            'submitted_at' => now(),
        ];
    }

    public function configure(): static
    {
        return $this->afterCreating(function (EnvironmentalConcern $concern) {
            if ($concern->reference === null) {
                $concern->forceFill(['reference' => EnvironmentalConcern::referenceFor($concern->id, $concern->submitted_at)])->save();
            }
        });
    }

    public function inMunicipality(Municipality $municipality): static
    {
        return $this->state(fn (array $attributes) => [
            'municipality_id' => $municipality->id,
            'barangay_id' => null,
        ]);
    }

    public function inBarangay(Barangay $barangay): static
    {
        return $this->state(fn (array $attributes) => [
            'municipality_id' => $barangay->municipality_id,
            'barangay_id' => $barangay->id,
        ]);
    }

    public function reportedBy(User $user): static
    {
        return $this->state(fn (array $attributes) => [
            'reporter_id' => $user->id,
        ]);
    }

    /**
     * Place the report directly in a status, bypassing the workflow. Use the
     * workflow service when the test needs history, points, or progress.
     */
    public function withStatus(ConcernStatus $status): static
    {
        return $this->state(fn (array $attributes) => [
            'status' => $status,
            'verified_at' => in_array($status, [ConcernStatus::Verified, ConcernStatus::Assigned, ConcernStatus::InProgress, ConcernStatus::Resolved], true) ? now() : null,
            'resolved_at' => $status === ConcernStatus::Resolved ? now() : null,
        ]);
    }
}
