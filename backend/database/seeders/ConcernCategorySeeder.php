<?php

namespace Database\Seeders;

use App\Models\ConcernCategory;
use Illuminate\Database\Seeder;

/**
 * Initial concern categories. Existing rows are left untouched so changes
 * made by administrators survive re-seeding.
 */
class ConcernCategorySeeder extends Seeder
{
    public function run(): void
    {
        $categories = [
            ['slug' => 'illegal-dumping', 'name' => 'Illegal Dumping', 'icon' => 'trash-2', 'description' => 'Waste dumped in unauthorized places such as roadsides, vacant lots, or waterways.'],
            ['slug' => 'improper-waste-disposal', 'name' => 'Improper Waste Disposal', 'icon' => 'package-x', 'description' => 'Unsegregated or uncollected waste, overflowing bins, or disposal against local rules.'],
            ['slug' => 'waste-burning', 'name' => 'Waste Burning', 'icon' => 'flame', 'description' => 'Open burning of garbage, plastics, or other waste.'],
            ['slug' => 'water-pollution', 'name' => 'Water Pollution', 'icon' => 'droplets', 'description' => 'Discharge or waste affecting rivers, creeks, canals, or drainage.'],
            ['slug' => 'coastal-pollution', 'name' => 'Coastal Pollution', 'icon' => 'waves', 'description' => 'Waste or pollution along beaches, shorelines, and coastal waters.'],
            ['slug' => 'other', 'name' => 'Other', 'icon' => 'circle-help', 'description' => 'Another environmental concern for MENRO review.'],
        ];

        foreach ($categories as $order => $category) {
            ConcernCategory::query()->firstOrCreate(
                ['slug' => $category['slug']],
                [...$category, 'sort_order' => $order + 1, 'is_active' => true],
            );
        }
    }
}
