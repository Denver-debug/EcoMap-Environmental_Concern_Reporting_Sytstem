<?php

namespace Database\Factories;

use App\Enums\RoleSlug;
use App\Enums\UserStatus;
use App\Models\Barangay;
use App\Models\District;
use App\Models\MenroOffice;
use App\Models\Municipality;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;

/**
 * @extends Factory<User>
 */
class UserFactory extends Factory
{
    /**
     * The current password being used by the factory.
     */
    protected static ?string $password;

    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'name' => fake()->name(),
            'email' => fake()->unique()->safeEmail(),
            'email_verified_at' => now(),
            'password' => static::$password ??= Hash::make('password'),
            'status' => UserStatus::Active,
            'remember_token' => Str::random(10),
        ];
    }

    /**
     * Indicate that the model's email address should be unverified.
     */
    public function unverified(): static
    {
        return $this->state(fn (array $attributes) => [
            'email_verified_at' => null,
        ]);
    }

    public function suspended(): static
    {
        return $this->state(fn (array $attributes) => [
            'status' => UserStatus::Suspended,
        ]);
    }

    public function residentOf(Municipality $municipality, ?Barangay $barangay = null): static
    {
        return $this->state(fn (array $attributes) => [
            'municipality_id' => $municipality->id,
            'barangay_id' => $barangay?->id,
        ]);
    }

    public function community(?Municipality $municipality = null, ?Barangay $barangay = null): static
    {
        $factory = $municipality !== null ? $this->residentOf($municipality, $barangay) : $this;

        return $factory->afterCreating(fn (User $user) => $user->assignRole(RoleSlug::Community));
    }

    public function systemAdmin(): static
    {
        return $this->afterCreating(fn (User $user) => $user->assignRole(RoleSlug::SystemAdmin));
    }

    public function districtAdmin(District $district): static
    {
        return $this->afterCreating(fn (User $user) => $user->assignRole(RoleSlug::DistrictAdmin, district: $district));
    }

    public function menroAdmin(MenroOffice $office): static
    {
        return $this->afterCreating(fn (User $user) => $user->assignRole(RoleSlug::MenroAdmin, $office));
    }

    public function menroStaff(MenroOffice $office): static
    {
        return $this->afterCreating(fn (User $user) => $user->assignRole(RoleSlug::MenroStaff, $office));
    }

    /**
     * The account of a barangay: it lives in and represents the barangay.
     */
    public function barangayOfficial(Barangay $barangay): static
    {
        return $this->state(fn (array $attributes) => [
            'municipality_id' => $barangay->municipality_id,
            'barangay_id' => $barangay->id,
        ])->afterCreating(function (User $user) use ($barangay) {
            $user->assignRole(RoleSlug::Community);
            $user->assignRole(RoleSlug::BarangayOfficial, barangay: $barangay);
        });
    }
}
