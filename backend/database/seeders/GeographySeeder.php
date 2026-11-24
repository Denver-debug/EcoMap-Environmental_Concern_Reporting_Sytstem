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
 *   Barangay centers are approximate OpenStreetMap points.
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
     * Approximate barangay centers [latitude, longitude] from the
     * OpenStreetMap place nodes (© OpenStreetMap contributors, ODbL),
     * so the analytics map can place each barangay without a boundary.
     * Left out: Buong Lupa and Manguyang (no node found) and Malayong (two
     * conflicting nodes). Set those from the administration screens.
     *
     * @var array<string, array{0: float, 1: float}>
     */
    private const GLORIA_CENTROIDS = [
        'Agos' => [12.9731100, 121.4464200],
        'Agsalin' => [12.8838300, 121.4727700],
        'Alma Villa' => [12.9618100, 121.4414200],
        'Andres Bonifacio' => [12.9881100, 121.4651900],
        'Balete' => [12.9349600, 121.4714400],
        'Banus' => [12.8885000, 121.4491400],
        'Banutan' => [12.9201000, 121.4343900],
        'Bulaklakan' => [12.9770200, 121.4766000],
        'Gaudencio Antonino' => [12.9110600, 121.4648800],
        'Guimbonan' => [12.9051500, 121.4748800],
        'Kawit' => [12.9624800, 121.4811900],
        'Lucio Laurel' => [12.9223900, 121.4621000],
        'Macario Adriatico' => [12.9442600, 121.4313000],
        'Malamig' => [12.9687000, 121.4098700],
        'Maligaya' => [12.9707500, 121.4720300],
        'Malubay' => [12.9395900, 121.4073500],
        'Maragooc' => [12.8965300, 121.4728600],
        'Mirayan' => [12.9392100, 121.3826900],
        'Narra' => [12.9537100, 121.4773100],
        'Papandungin' => [12.9383600, 121.4499100],
        'San Antonio' => [12.9450100, 121.4926700],
        'Santa Maria' => [12.9039500, 121.4555600],
        'Santa Theresa' => [12.9179500, 121.4821000],
        'Tambong' => [12.9720400, 121.4888600],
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
            $barangay = Barangay::query()->firstOrCreate(['municipality_id' => $gloria->id, 'name' => $name]);

            // Fill a missing center only, so a configured one is never overwritten.
            if (isset(self::GLORIA_CENTROIDS[$name]) && $barangay->centroid_lat === null && $barangay->centroid_lng === null) {
                [$lat, $lng] = self::GLORIA_CENTROIDS[$name];
                $barangay->forceFill(['centroid_lat' => $lat, 'centroid_lng' => $lng])->save();
            }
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
