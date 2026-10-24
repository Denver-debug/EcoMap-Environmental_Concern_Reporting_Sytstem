<?php

namespace Database\Seeders;

use App\Enums\PointEvent;
use App\Models\PointRule;
use Illuminate\Database\Seeder;

/**
 * Platform default: 25 EcoPoints once a report is verified. Resolution adds
 * no further credit by default. Existing rules are left untouched.
 */
class PointRuleSeeder extends Seeder
{
    public function run(): void
    {
        PointRule::query()->firstOrCreate(
            ['municipality_id' => null, 'event' => PointEvent::ReportVerified],
            ['points' => 25, 'is_active' => true],
        );

        PointRule::query()->firstOrCreate(
            ['municipality_id' => null, 'event' => PointEvent::ReportResolved],
            ['points' => 0, 'is_active' => true],
        );
    }
}
