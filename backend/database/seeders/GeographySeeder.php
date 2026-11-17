<?php

namespace Database\Seeders;

use App\Models\Barangay;
use App\Models\District;
use App\Models\MenroOffice;
use App\Models\Municipality;
use App\Models\Province;
use Illuminate\Database\Seeder;

/**
 * Initial deployment geography: Oriental Mindoro's 2nd District with MENRO
 * Gloria as the configured office.
 *
 * - Barangay names follow the Philippine Standard Geographic Code (PSGC)
 *   listing for Gloria. Verify them against the latest PSGC release before
 *   production use.
 * - The map center is an approximate point for the town proper. No
 *   municipal boundary is seeded because no verified boundary is bundled.
 * - The other district municipalities are listed as not yet onboarded, with
 *   no geographic or office data, so they can be onboarded through the
 *   administration screens later.
 */
class GeographySeeder extends Seeder
{
    /**
     * @var list<string>
     */
    private const GLORIA_BARANGAYS = [
        'Agos', 'Agsalin', 'Alma Villa', 'Andres Bonifacio', 'Balete', 'Banus', 'Banutan', 'Bulaklakan',
        'Buong Lupa', 'Gaudencio Antonino', 'Guimbonan', 'Kawit', 'Lucio Laurel', 'Macario Adriatico',
        'Malamig', 'Malayong', 'Maligaya', 'Malubay', 'Manguyang', 'Maragooc', 'Mirayan', 'Narra',
        'Papandungin', 'San Antonio', 'Santa Maria', 'Santa Theresa', 'Tambong',
    ];

    /**
     * @var list<string>
     */
    private const OTHER_DISTRICT_MUNICIPALITIES = ['Bansud', 'Bongabong', 'Bulalacao', 'Mansalay', 'Pinamalayan', 'Roxas'];

    public function run(): void
    {
        $province = Province::query()->firstOrCreate(['name' => 'Oriental Mindoro'], ['region' => 'MIMAROPA Region']);
        $district = District::query()->firstOrCreate(['province_id' => $province->id, 'name' => '2nd District']);

        $gloria = Municipality::query()->firstOrCreate(
            ['province_id' => $province->id, 'name' => 'Gloria'],
            [
                'district_id' => $district->id,
                'slug' => 'gloria',
                'timezone' => 'Asia/Manila',
                'center_lat' => 12.9700,
                'center_lng' => 121.4790,
                'default_zoom' => 13,
                'is_active' => true,
                'onboarded_at' => now(),
            ],
        );

        MenroOffice::query()->firstOrCreate(
            ['municipality_id' => $gloria->id],
            ['name' => 'MENRO Gloria', 'is_active' => true],
        );

        foreach (self::GLORIA_BARANGAYS as $name) {
            Barangay::query()->firstOrCreate(['municipality_id' => $gloria->id, 'name' => $name]);
        }

        foreach (self::OTHER_DISTRICT_MUNICIPALITIES as $name) {
            Municipality::query()->firstOrCreate(
                ['province_id' => $province->id, 'name' => $name],
                [
                    'district_id' => $district->id,
                    'slug' => str($name)->slug()->toString(),
                    'timezone' => 'Asia/Manila',
                    'is_active' => false,
                ],
            );
        }
    }
}
