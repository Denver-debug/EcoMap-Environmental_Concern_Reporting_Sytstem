<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;

class DatabaseSeeder extends Seeder
{
    /**
     * Seed the application's database.
     *
     * Reference data is always seeded and is safe to re-run. Demonstration
     * data is added only outside production: development accounts are
     * restored on every run, sample records only once.
     */
    public function run(): void
    {
        $this->call([
            RoleSeeder::class,
            GeographySeeder::class,
            ConcernCategorySeeder::class,
            BadgeSeeder::class,
            PointRuleSeeder::class,
        ]);

        if (! app()->isProduction() && config('ecomap.seed_demo')) {
            $this->call(DemoSeeder::class);
        }
    }
}
