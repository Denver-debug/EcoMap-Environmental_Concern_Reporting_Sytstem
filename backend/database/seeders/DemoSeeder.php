<?php

namespace Database\Seeders;

use App\Enums\BadgeCriteria;
use App\Enums\ChallengeStatus;
use App\Enums\ConcernPriority;
use App\Enums\ConcernStatus;
use App\Enums\PointTransactionType;
use App\Enums\ResponseVisibility;
use App\Enums\RoleSlug;
use App\Enums\UserStatus;
use App\Models\Badge;
use App\Models\Barangay;
use App\Models\Challenge;
use App\Models\ChallengeParticipation;
use App\Models\ConcernCategory;
use App\Models\EcoEventRegistration;
use App\Models\EnvironmentalConcern;
use App\Models\MenroOffice;
use App\Models\Municipality;
use App\Models\Province;
use App\Models\User;
use App\Services\Challenges\ChallengeLifecycleService;
use App\Services\Challenges\ChallengeService;
use App\Services\Challenges\ContestService;
use App\Services\ConcernWorkflowService;
use App\Services\EcoEventService;
use App\Services\GalleryService;
use App\Services\PointLedger;
use App\Services\RewardService;
use Carbon\CarbonImmutable;
use GdImage;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Seeder;
use Illuminate\Http\UploadedFile;
use Illuminate\Validation\ValidationException;
use RuntimeException;

/**
 * DEMONSTRATION DATA ONLY. Not live municipal records.
 *
 * Creates development accounts (password "password"), sample reports, and
 * challenges for MENRO Gloria plus a fictional "Demo Town" tenant used to
 * demonstrate data isolation. Every report is driven through the real
 * workflow services with backdated timestamps, so status history, EcoPoints,
 * badges, and challenge progress are internally consistent. All records are
 * flagged is_demo and photos are generated placeholders labelled as samples.
 *
 * Never runs in production. Development accounts are restored on every run
 * (password, active status, roles); the records are seeded once. Rebuild
 * them with `migrate:fresh --seed`.
 */
class DemoSeeder extends Seeder
{
    private ConcernWorkflowService $workflow;

    private CarbonImmutable $now;

    /**
     * @var array<string, int>
     */
    private array $categories = [];

    /**
     * @var list<string>
     */
    private array $temporaryFiles = [];

    /**
     * @var array<string, list<string>>
     */
    private const DESCRIPTIONS = [
        'illegal-dumping' => [
            'Sacks of mixed household waste were dumped beside the road and are starting to block the drainage.',
            'A growing pile of garbage has appeared on the vacant lot. Stray animals are scattering it onto the road.',
            'Construction debris and plastic waste were left near the creek overnight.',
        ],
        'improper-waste-disposal' => [
            'The communal bin is overflowing and waste has not been collected for several days.',
            'Unsegregated waste is being left outside the collection point every evening.',
            'Plastic and food waste are mixed together at the market drop-off area.',
        ],
        'waste-burning' => [
            'Plastic waste is being burned in the evening and the smoke reaches nearby houses.',
            'A burn pile of mixed garbage beside the farm road is lit almost every day.',
            'Residents are burning leaves together with plastic bottles and wrappers.',
        ],
        'water-pollution' => [
            'Dark, foul-smelling water is flowing from a drainage pipe into the creek.',
            'The canal is clogged with plastic waste and the water has turned murky.',
            'Oily residue is visible on the stream near the washing area.',
        ],
        'coastal-pollution' => [
            'Plastic bottles and styrofoam washed up along the shoreline after high tide.',
            'Fishing nets and household waste are tangled near the boat landing.',
            'Garbage is accumulating at the river mouth and spreading along the beach.',
        ],
        'other' => [
            'Strong odor from an animal pen is affecting nearby houses; requesting MENRO advice.',
            'Mangrove seedlings near the shore appear to have been cut.',
        ],
    ];

    /**
     * Places where demonstration reports concentrate, as [north, east]
     * offsets in degrees from the town center, inside the area the plain
     * scatter covers. Real reports cluster around markets, waterways, and
     * dumpsites; clusters make the risk map show that instead of noise.
     *
     * @var list<array{name: string, offset: array{0: float, 1: float}, spread: float, weight: int, categories: list<string>}>
     */
    private const HOTSPOTS = [
        ['name' => 'Public market', 'offset' => [0.002, -0.004], 'spread' => 0.0015, 'weight' => 5, 'categories' => ['improper-waste-disposal', 'illegal-dumping']],
        ['name' => 'Creek and riverbank', 'offset' => [0.014, -0.012], 'spread' => 0.002, 'weight' => 4, 'categories' => ['water-pollution', 'illegal-dumping']],
        ['name' => 'Open dumpsite', 'offset' => [-0.021, -0.024], 'spread' => 0.0013, 'weight' => 4, 'categories' => ['illegal-dumping', 'waste-burning']],
        ['name' => 'Boat landing', 'offset' => [0.024, 0.005], 'spread' => 0.0018, 'weight' => 3, 'categories' => ['coastal-pollution']],
        ['name' => 'Farm roads', 'offset' => [-0.008, -0.019], 'spread' => 0.003, 'weight' => 2, 'categories' => ['waste-burning']],
    ];

    /**
     * @var list<string>
     */
    private const LOCATIONS = [
        'Roadside drainage', 'Creek near the bridge', 'Vacant lot behind the market', 'Barangay road',
        'Riverbank', 'Shoreline near the boat landing', 'Farm road', 'School perimeter', 'Covered court area',
    ];

    /**
     * @var list<string>
     */
    private const RESPONSES = [
        'Site inspected; the concern is confirmed. Collection coordinated with barangay personnel.',
        'Team deployed with tools and sacks. Coordination with the barangay captain is ongoing.',
        'Area cordoned off and residents advised. Follow-up visit scheduled.',
        'Waste partially collected; remaining items scheduled for pickup tomorrow.',
    ];

    /**
     * @var list<string>
     */
    private const RESOLUTIONS = [
        'Waste removed for proper disposal and the area cleared. Barangay personnel briefed on monitoring.',
        'Burning stopped and residents reminded of the ordinance. No new incidents on follow-up visit.',
        'Canal cleared and flow restored. Signage installed near the outfall.',
        'Shoreline cleanup completed with volunteers; collected waste handed to the hauler.',
    ];

    public function run(ConcernWorkflowService $workflow, ChallengeService $challenges, ChallengeLifecycleService $lifecycle, EcoEventService $events, PointLedger $ledger): void
    {
        if (app()->isProduction()) {
            $this->command?->error('Demonstration data is never seeded in production.');

            return;
        }

        mt_srand(20261024);
        $this->workflow = $workflow;
        $this->now = CarbonImmutable::now()->subMinutes(5);
        $this->categories = ConcernCategory::query()->pluck('id', 'slug')->map(fn ($id) => (int) $id)->all();

        $gloria = Municipality::query()->where('slug', 'gloria')->firstOrFail();
        $gloriaOffice = $gloria->office ?? throw new RuntimeException('Run GeographySeeder first.');
        $barangays = $gloria->barangays()->get()->keyBy('name');

        // Accounts ---------------------------------------------------------
        $systemAdmin = $this->user('Platform Administrator', 'admin@ecomap.test');
        $systemAdmin->assignRole(RoleSlug::SystemAdmin);

        $districtAdmin = $this->user('District Coordinator', 'district@ecomap.test');
        $districtAdmin->assignRole(RoleSlug::DistrictAdmin, district: $gloria->district);

        $maria = $this->user('Maria Santos', 'maria.santos@ecomap.test', $gloria);
        $maria->assignRole(RoleSlug::MenroAdmin, $gloriaOffice);
        $joel = $this->user('Joel Mendoza', 'joel.mendoza@ecomap.test', $gloria);
        $joel->assignRole(RoleSlug::MenroStaff, $gloriaOffice);
        $liza = $this->user('Liza Ramos', 'liza.ramos@ecomap.test', $gloria);
        $liza->assignRole(RoleSlug::MenroStaff, $gloriaOffice);

        $ana = $this->user('Ana Reyes', 'ana.reyes@ecomap.test', $gloria, $barangays->get('Maligaya'));
        $ana->assignRole(RoleSlug::Community);

        $residents = collect([
            ['Ramon Dela Cruz', 'Agos'], ['Grace Villanueva', 'Balete'], ['Paolo Garcia', 'Narra'],
            ['Liezl Mercado', 'Kawit'], ['Mark Bautista', 'San Antonio'], ['Joy Fernandez', 'Malamig'],
            ['Carlo Navarro', 'Santa Maria'],
        ])->map(function (array $person) use ($gloria, $barangays) {
            $email = str($person[0])->lower()->replace(' ', '.')->append('@ecomap.test')->toString();
            $user = $this->user($person[0], $email, $gloria, $barangays->get($person[1]));
            $user->assignRole(RoleSlug::Community);

            return $user;
        })->all();

        // Barangay accounts: each speaks for its barangay in contests and clean-ups.
        $officials = collect([['Rodel Aquino', 'Maligaya'], ['Teresa Lim', 'Malamig'], ['Nestor Pascual', 'Agos']])
            ->mapWithKeys(function (array $person) use ($gloria, $barangays) {
                $barangay = $barangays->get($person[1]);
                $official = $this->user($person[0], 'brgy.'.str($person[1])->lower()->replace(' ', '-').'@ecomap.test', $gloria, $barangay);
                $official->assignRole(RoleSlug::Community);
                $official->assignRole(RoleSlug::BarangayOfficial, barangay: $barangay);

                return [$person[1] => $official];
            });

        [$demoTown, $demoOffice] = $this->demoTenant();
        $dana = $this->user('Dana Cruz', 'demo.admin@ecomap.test', $demoTown);
        $dana->assignRole(RoleSlug::MenroAdmin, $demoOffice);
        $eli = $this->user('Eli Torres', 'demo.staff@ecomap.test', $demoTown);
        $eli->assignRole(RoleSlug::MenroStaff, $demoOffice);
        $rina = $this->user('Rina Lopez', 'demo.resident@ecomap.test', $demoTown, $demoTown->barangays()->first());
        $rina->assignRole(RoleSlug::Community);

        if (EnvironmentalConcern::query()->where('is_demo', true)->exists()) {
            $this->command?->warn('Development accounts restored. Demonstration records already exist; use `php artisan migrate:fresh --seed` to rebuild them.');

            return;
        }

        // Challenges (created first so verified reports earn progress) -----
        $coastalGuardian = Badge::query()->firstOrCreate(['slug' => 'coastal-guardian'], [
            'name' => 'Coastal Guardian',
            'description' => 'Completed the October verified reporting drive.',
            'icon' => 'shield-check',
            'criteria_type' => BadgeCriteria::Manual,
            'threshold' => 1,
            'is_active' => true,
        ]);

        $drive = $challenges->create([
            'title' => 'October Verified Reporting Drive',
            'description' => 'Help MENRO Gloria find and respond to environmental concerns faster. Three verified reports complete the drive.',
            'instructions' => 'Submit accurate reports with a clear photo and location. Only reports that MENRO verifies count.',
            'type' => 'verified_reporting', 'scope' => 'municipality', 'municipality_id' => $gloria->id,
            'starts_at' => $this->now->subDays(25), 'ends_at' => $this->now->addDays(20),
            'requires_enrollment' => false, 'metric' => 'verified_reports', 'target_value' => 3,
            'scoring_method' => 'goal_completion', 'reward_points' => 50, 'reward_badge_id' => $coastalGuardian->id,
            'per_user_daily_cap' => 3,
        ], [], [], $maria, true);
        $lifecycle->apply($drive, 'publish', $maria);

        $launch = $challenges->create([
            'title' => 'EcoMap Launch Mission',
            'description' => 'Get your first report verified on EcoMap.',
            'instructions' => 'Any verified environmental concern in a participating municipality counts.',
            'type' => 'time_bound_mission', 'scope' => 'platform', 'municipality_id' => null,
            'starts_at' => $this->now->subDays(60), 'ends_at' => $this->now->addDays(30),
            'requires_enrollment' => false, 'metric' => 'verified_reports', 'target_value' => 1,
            'scoring_method' => 'goal_completion', 'reward_points' => 20,
        ], [], [], $systemAdmin, true);
        $lifecycle->apply($launch, 'publish', $systemAdmin);

        $barangayEco = $challenges->create([
            'title' => 'Barangay Eco Challenge · Q3',
            'description' => 'Which barangay can contribute the most verified reports? Contributors from the leading barangay earn a reward.',
            'instructions' => 'Reports count toward the barangay where the concern is located.',
            'type' => 'barangay_eco', 'scope' => 'municipality', 'municipality_id' => $gloria->id,
            'starts_at' => $this->now->subDays(100), 'ends_at' => $this->now->subDays(40),
            'requires_enrollment' => false, 'metric' => 'verified_reports', 'target_value' => 1,
            'scoring_method' => 'ranked_barangay', 'reward_points' => 30,
        ], [], [], $maria, true);
        // Seeded as already running; the scheduler completes it below.
        $barangayEco->forceFill(['status' => ChallengeStatus::Active, 'published_at' => $barangayEco->starts_at])->save();

        $waterWatch = $challenges->create([
            'title' => 'Water Watch Mission',
            'description' => 'Report water pollution in creeks, canals, and drainage. Enroll to take part.',
            'instructions' => 'Enroll first, then submit verified water pollution reports.',
            'type' => 'time_bound_mission', 'scope' => 'municipality', 'municipality_id' => $gloria->id,
            'starts_at' => $this->now->addDays(5), 'ends_at' => $this->now->addDays(35),
            'requires_enrollment' => true, 'metric' => 'verified_reports', 'target_value' => 2,
            'scoring_method' => 'goal_completion', 'reward_points' => 40,
        ], [], [$this->categories['water-pollution']], $maria, true);
        $lifecycle->apply($waterWatch, 'publish', $maria);
        ChallengeParticipation::query()->create(['challenge_id' => $waterWatch->id, 'user_id' => $ana->id, 'barangay_id' => $ana->barangay_id, 'enrolled_at' => $this->now]);

        $challenges->create([
            'title' => 'Waste Burning Awareness Drive',
            'description' => 'Draft: reward residents who report several kinds of concerns, starting with waste burning.',
            'instructions' => 'Report at least three different concern categories.',
            'type' => 'custom', 'scope' => 'municipality', 'municipality_id' => $gloria->id,
            'starts_at' => $this->now->addDays(14), 'ends_at' => $this->now->addDays(44),
            'requires_enrollment' => false, 'metric' => 'distinct_categories', 'target_value' => 3,
            'scoring_method' => 'goal_completion', 'reward_points' => 60,
        ], [], [], $maria, true);

        // Reports ----------------------------------------------------------
        $staff = [$joel, $liza];
        $this->anasReports($ana, $gloria, $barangays->all(), $maria, $joel, $liza);

        $pool = $barangays->values()->all();
        for ($index = 0; $index < 52; $index++) {
            $reporter = $residents[$index % count($residents)];
            $ageDays = mt_rand(1, 118);
            $target = $this->statusForAge($ageDays);
            $placed = $this->hotspotReport($gloria);

            $this->report(
                reporter: $reporter,
                municipality: $gloria,
                categorySlug: $placed['category'],
                barangay: mt_rand(1, 100) <= 70 && $reporter->barangay !== null ? $reporter->barangay : $pool[mt_rand(0, count($pool) - 1)],
                submittedAt: $this->now->subDays($ageDays)->subMinutes(mt_rand(0, 600)),
                target: $target,
                admin: $maria,
                staff: $staff[mt_rand(0, 1)],
                priority: mt_rand(1, 100) <= 12 ? ConcernPriority::High : ConcernPriority::Normal,
                point: $placed['point'],
            );
        }

        foreach ([[ConcernStatus::Resolved, 30], [ConcernStatus::InProgress, 6], [ConcernStatus::Submitted, 1], [ConcernStatus::Verified, 3], [ConcernStatus::Rejected, 12], [ConcernStatus::Assigned, 4]] as [$status, $days]) {
            $this->report($rina, $demoTown, $this->pickCategory(), $demoTown->barangays()->inRandomOrder()->first(), $this->now->subDays($days), $status, $dana, $eli);
        }

        // Complete challenges whose end date has passed (issues rewards).
        $lifecycle->syncDue();

        $this->ecoEvents($events, $ledger, $gloria, $barangays, $maria, $joel, [$ana, ...$residents]);

        $this->gallery($challenges, $lifecycle, $gloria, $maria, $joel, $ana, $residents, $officials);

        $this->rewards(app(RewardService::class), $gloria, $maria, $joel, $ana);

        $this->cleanup();

        $this->command?->info('Demonstration data seeded. Development accounts use the password "password".');
    }

    /**
     * Eco events for MENRO Gloria: a finished mangrove planting with
     * attendance and credited points, two upcoming events with
     * registrations, and a draft.
     *
     * @param  Collection<string, Barangay>  $barangays
     * @param  list<User>  $residents  Ana first
     */
    private function ecoEvents(EcoEventService $events, PointLedger $ledger, Municipality $gloria, Collection $barangays, User $maria, User $joel, array $residents): void
    {
        $at = fn (int $days, int $hour) => $this->now->setTimezone($gloria->timezone)->addDays($days)->setTime($hour, 0)->utc();
        $place = fn (string $barangay) => [
            'barangay_id' => $barangays->get($barangay)?->id,
            'latitude' => $barangays->get($barangay)?->centroid_lat,
            'longitude' => $barangays->get($barangay)?->centroid_lng,
        ];

        $mangroves = $events->create([
            'municipality_id' => $gloria->id, ...$place('Maligaya'),
            'title' => 'Mangrove Planting at Maligaya Cove',
            'description' => 'Plant 500 mangrove propagules with MENRO Gloria to shield the cove from storm surge.',
            'type' => 'mangrove_planting', 'location_name' => 'Maligaya Cove, beside the fish port',
            'starts_at' => $at(-12, 7), 'ends_at' => $at(-12, 10), 'capacity' => 40, 'points' => 40,
            'what_to_bring' => 'Old clothes you can get muddy, a hat, and drinking water.',
        ], $maria, true);
        $mangroves->forceFill(['status' => 'published', 'published_at' => $at(-24, 9), 'reminded_at' => $at(-13, 7)])->save();

        foreach (array_slice($residents, 0, 6) as $index => $resident) {
            $registration = EcoEventRegistration::query()->create([
                'eco_event_id' => $mangroves->id,
                'user_id' => $resident->id,
                'barangay_id' => $resident->barangay_id,
                'ticket_code' => EcoEventRegistration::newTicketCode(),
                'registered_at' => $at(-20 + $index, 18),
            ]);

            // The last registrant did not show up.
            if ($index === 5) {
                continue;
            }

            $checkedInAt = $mangroves->starts_at->addMinutes(10 + $index * 4);
            $registration->forceFill(['checked_in_at' => $checkedInAt, 'checked_in_by_id' => $joel->id, 'check_in_method' => 'ticket'])->save();
            $ledger->award(
                user: $resident,
                points: $mangroves->points,
                type: PointTransactionType::EventAttendance,
                reason: 'Attended · '.$mangroves->title,
                idempotencyKey: sprintf('event:%d:user:%d', $mangroves->id, $resident->id),
                municipalityId: $gloria->id,
                ecoEventId: $mangroves->id,
                at: $checkedInAt,
            );
        }

        $cleanUp = $events->create([
            'municipality_id' => $gloria->id, ...$place('Malamig'),
            'title' => 'Coastal Clean-up Day · Malamig Shoreline',
            'description' => 'Clear plastic and fishing gear from the shoreline before the northeast monsoon brings more ashore. Sacks are provided and the waste is sorted on site.',
            'type' => 'coastal_clean_up', 'location_name' => 'Malamig shoreline, near the chapel',
            'starts_at' => $at(6, 6), 'ends_at' => $at(6, 9), 'capacity' => 60, 'points' => 30,
            'what_to_bring' => 'Gloves, a hat, and a refillable water bottle.',
        ], $maria, true);
        $events->apply($cleanUp, 'publish', $maria);

        foreach (array_slice($residents, 0, 4) as $resident) {
            $events->register($cleanUp, $resident);
        }

        $treePlanting = $events->create([
            'municipality_id' => $gloria->id, ...$place('Agos'),
            'title' => 'Tree Planting at the Agos Watershed',
            'description' => 'Plant native narra and molave seedlings along the upland watershed that feeds the Agos river.',
            'type' => 'tree_planting', 'location_name' => 'Agos watershed trailhead',
            'starts_at' => $at(15, 7), 'ends_at' => $at(15, 11), 'capacity' => null, 'points' => 40,
            'what_to_bring' => 'Closed shoes, a hat, and a packed snack.',
        ], $maria, true);
        $events->apply($treePlanting, 'publish', $maria);

        foreach (array_slice($residents, 3, 2) as $resident) {
            $events->register($treePlanting, $resident);
        }

        $events->create([
            'municipality_id' => $gloria->id, 'barangay_id' => null,
            'title' => 'Waste Segregation Seminar',
            'description' => 'Draft: a short session on segregating household waste under RA 9003, with a question-and-answer portion.',
            'type' => 'seminar', 'location_name' => 'Gloria Municipal Hall, session room',
            'starts_at' => $at(25, 14), 'ends_at' => $at(25, 16), 'capacity' => 80, 'points' => 15,
        ], $maria, true);
    }

    /**
     * Ana's reports mirror the community reference screens: eight reports,
     * two in review, three resolved.
     *
     * @param  array<string, Barangay>  $barangays
     */
    private function anasReports(User $ana, Municipality $gloria, array $barangays, User $maria, User $joel, User $liza): void
    {
        $this->report($ana, $gloria, 'illegal-dumping', $barangays['Maligaya'], $this->now->setTimezone('Asia/Manila')->subDays(10)->setTime(8, 42)->utc(), ConcernStatus::Resolved, $maria, $joel,
            description: 'Mixed household waste is blocking the roadside drainage near the barangay road. The pile has grown over the past three days.',
            location: 'Roadside drainage',
            resolution: 'Mixed household waste removed for proper disposal. Roadside drainage cleared; flow restored. Barangay personnel briefed on follow-up monitoring.');
        $this->report($ana, $gloria, 'waste-burning', $barangays['Maligaya'], $this->now->subDays(41), ConcernStatus::Resolved, $maria, $liza);
        $this->report($ana, $gloria, 'coastal-pollution', $barangays['Santa Maria'], $this->now->subDays(72), ConcernStatus::Resolved, $maria, $joel);
        $this->report($ana, $gloria, 'water-pollution', $barangays['Maligaya'], $this->now->subDays(6), ConcernStatus::InProgress, $maria, $joel);
        $this->report($ana, $gloria, 'improper-waste-disposal', $barangays['Malubay'], $this->now->subDays(3), ConcernStatus::Assigned, $maria, $liza);
        $this->report($ana, $gloria, 'illegal-dumping', $barangays['Agos'], $this->now->subDays(2), ConcernStatus::Verified, $maria, $joel);
        $this->report($ana, $gloria, 'waste-burning', $barangays['Maligaya'], $this->now->subDay(), ConcernStatus::UnderVerification, $maria, $joel);
        $this->report($ana, $gloria, 'other', $barangays['Maligaya'], $this->now->subHours(5), ConcernStatus::Submitted, $maria, $joel);
    }

    /**
     * @param  array{0: float, 1: float}|null  $point  [latitude, longitude]; scattered around the center when null
     */
    private function report(
        User $reporter,
        Municipality $municipality,
        string $categorySlug,
        ?Barangay $barangay,
        CarbonImmutable $submittedAt,
        ConcernStatus $target,
        User $admin,
        User $staff,
        ConcernPriority $priority = ConcernPriority::Normal,
        ?string $description = null,
        ?string $location = null,
        ?string $resolution = null,
        ?array $point = null,
    ): EnvironmentalConcern {
        $point ??= $this->scatterPoint($municipality);
        $clock = $submittedAt;
        $advance = function (float $minHours, float $maxHours) use (&$clock): CarbonImmutable {
            $clock = $clock->addMinutes(mt_rand((int) ($minHours * 60), (int) ($maxHours * 60)));

            return $clock = $clock->min($this->now);
        };

        $concern = $this->workflow->submit($reporter, [
            'municipality_id' => $municipality->id,
            'barangay_id' => $barangay?->id,
            'concern_category_id' => $this->categories[$categorySlug],
            'description' => $description ?? $this->pick(self::DESCRIPTIONS[$categorySlug]),
            'location_description' => $location ?? $this->pick(self::LOCATIONS),
            'latitude' => round($point[0], 7),
            'longitude' => round($point[1], 7),
            'location_source' => mt_rand(0, 1) === 1 ? 'gps' : 'manual',
            'is_demo' => true,
        ], mt_rand(1, 100) <= 75 ? [$this->samplePhoto($categorySlug, 'before')] : [], $submittedAt);

        if ($priority === ConcernPriority::High) {
            $this->workflow->setPriority($concern, $priority, $admin);
        }

        if ($target === ConcernStatus::Submitted) {
            return $concern;
        }

        $this->workflow->transition($concern, ConcernStatus::UnderVerification, $admin, at: $advance(0.2, 6));

        if ($target === ConcernStatus::UnderVerification) {
            return $concern;
        }

        if ($target === ConcernStatus::Rejected) {
            $this->workflow->transition($concern, ConcernStatus::Rejected, $admin, 'The location and photo did not show an environmental concern that MENRO can act on.', at: $advance(1, 12));

            return $concern;
        }

        if ($target === ConcernStatus::Duplicate) {
            $original = EnvironmentalConcern::query()
                ->where('municipality_id', $municipality->id)
                ->where('id', '!=', $concern->id)
                ->whereIn('status', [ConcernStatus::Verified, ConcernStatus::Assigned, ConcernStatus::InProgress, ConcernStatus::Resolved])
                ->inRandomOrder()
                ->first();

            if ($original !== null) {
                $this->workflow->transition($concern, ConcernStatus::Duplicate, $admin, 'This concern is already being handled under an earlier report.', duplicateOf: $original, at: $advance(1, 12));

                return $concern;
            }
        }

        $this->workflow->transition($concern, ConcernStatus::Verified, $admin, internalNote: 'Photo and location checked against barangay records.', at: $advance(0.5, 20));

        if ($target === ConcernStatus::Verified || $target === ConcernStatus::Duplicate) {
            return $concern;
        }

        $assignedAt = $advance(0.2, 12);
        $this->workflow->assign($concern, $staff, $admin, $assignedAt->addDays(mt_rand(1, 4)), 'Please inspect and coordinate with the barangay.', $assignedAt);

        if ($target === ConcernStatus::Assigned) {
            return $concern;
        }

        $this->workflow->respond($concern, $staff, $this->pick(self::RESPONSES), ResponseVisibility::Public, startWork: true, at: $advance(2, 30));

        if (mt_rand(1, 100) <= 40) {
            $this->workflow->respond($concern, $staff, 'Internal: coordinate hauler schedule with the municipal engineering office.', ResponseVisibility::Internal, at: $advance(1, 20));
        }

        if ($target === ConcernStatus::InProgress) {
            return $concern;
        }

        $this->workflow->resolve($concern, $staff, $resolution ?? $this->pick(self::RESOLUTIONS), [$this->samplePhoto($categorySlug, 'after')], $advance(20, 110));

        return $concern;
    }

    private function statusForAge(int $ageDays): ConcernStatus
    {
        $roll = mt_rand(1, 100);

        if ($ageDays <= 2) {
            return $roll <= 50 ? ConcernStatus::Submitted : ConcernStatus::UnderVerification;
        }

        if ($ageDays <= 7) {
            return match (true) {
                $roll <= 15 => ConcernStatus::Submitted,
                $roll <= 30 => ConcernStatus::Verified,
                $roll <= 55 => ConcernStatus::Assigned,
                default => ConcernStatus::InProgress,
            };
        }

        return match (true) {
            $roll <= 58 => ConcernStatus::Resolved,
            $roll <= 68 => ConcernStatus::InProgress,
            $roll <= 72 => ConcernStatus::Assigned,
            $roll <= 76 => ConcernStatus::Verified,
            $roll <= 86 => ConcernStatus::Rejected,
            $roll <= 92 => ConcernStatus::Duplicate,
            $roll <= 96 => ConcernStatus::UnderVerification,
            default => ConcernStatus::Submitted,
        };
    }

    /**
     * An approximate demonstration pin anywhere around the town center.
     *
     * @return array{0: float, 1: float}
     */
    private function scatterPoint(Municipality $municipality): array
    {
        return [
            (float) $municipality->center_lat + mt_rand(-380, 380) / 10000,
            (float) $municipality->center_lng + mt_rand(-320, 90) / 10000,
        ];
    }

    /**
     * A pin near one of the hotspots most of the time, otherwise anywhere in
     * town, with a category that usually fits the place.
     *
     * @return array{point: array{0: float, 1: float}, category: string}
     */
    private function hotspotReport(Municipality $municipality): array
    {
        if (mt_rand(1, 100) <= 15) {
            return ['point' => $this->scatterPoint($municipality), 'category' => $this->pickCategory()];
        }

        $roll = mt_rand(1, array_sum(array_column(self::HOTSPOTS, 'weight')));
        $hotspot = self::HOTSPOTS[0];

        foreach (self::HOTSPOTS as $candidate) {
            $roll -= $candidate['weight'];

            if ($roll <= 0) {
                $hotspot = $candidate;
                break;
            }
        }

        [$north, $east] = $this->normalPair();

        return [
            'point' => [
                (float) $municipality->center_lat + $hotspot['offset'][0] + $north * $hotspot['spread'],
                (float) $municipality->center_lng + $hotspot['offset'][1] + $east * $hotspot['spread'],
            ],
            'category' => mt_rand(1, 100) <= 70 ? $this->pick($hotspot['categories']) : $this->pickCategory(),
        ];
    }

    /**
     * Two independent standard normal values (Box–Muller), clamped so pins
     * stay near their hotspot.
     *
     * @return array{0: float, 1: float}
     */
    private function normalPair(): array
    {
        $radius = sqrt(-2 * log(mt_rand(1, mt_getrandmax()) / mt_getrandmax()));
        $angle = 2 * M_PI * mt_rand(0, mt_getrandmax()) / mt_getrandmax();

        return [
            max(-2.5, min(2.5, $radius * cos($angle))),
            max(-2.5, min(2.5, $radius * sin($angle))),
        ];
    }

    private function pickCategory(): string
    {
        $roll = mt_rand(1, 100);

        return match (true) {
            $roll <= 32 => 'illegal-dumping',
            $roll <= 52 => 'improper-waste-disposal',
            $roll <= 67 => 'waste-burning',
            $roll <= 80 => 'water-pollution',
            $roll <= 93 => 'coastal-pollution',
            default => 'other',
        };
    }

    /**
     * @template T
     *
     * @param  list<T>  $options
     * @return T
     */
    private function pick(array $options): mixed
    {
        return $options[mt_rand(0, count($options) - 1)];
    }

    private function user(string $name, string $email, ?Municipality $municipality = null, ?Barangay $barangay = null): User
    {
        $user = User::query()->firstOrNew(['email' => $email]);

        if ($user->exists && ! $user->is_demo) {
            throw new RuntimeException("{$email} belongs to an account that is not demonstration data; refusing to modify it.");
        }

        $user->fill(['name' => $name, 'password' => 'password', 'municipality_id' => $municipality?->id, 'barangay_id' => $barangay?->id]);
        $user->forceFill(['is_demo' => true, 'status' => UserStatus::Active, 'email_verified_at' => $user->email_verified_at ?? $this->now])->save();

        return $user;
    }

    /**
     * A clearly fictional tenant used to demonstrate cross-municipality
     * isolation. Its map center is offshore so it is never mistaken for a
     * real town.
     *
     * @return array{0: Municipality, 1: MenroOffice}
     */
    private function demoTenant(): array
    {
        $province = Province::query()->firstOrCreate(['name' => 'Demo Province'], ['region' => 'Demonstration only']);

        $town = Municipality::query()->firstOrCreate(['province_id' => $province->id, 'name' => 'Demo Town'], [
            'slug' => 'demo-town',
            'timezone' => 'Asia/Manila',
            'center_lat' => 12.7500,
            'center_lng' => 121.7500,
            'default_zoom' => 13,
            'is_active' => true,
            'is_demo' => true,
            'onboarded_at' => $this->now,
        ]);

        $office = MenroOffice::query()->firstOrCreate(['municipality_id' => $town->id], ['name' => 'MENRO Demo Town', 'is_active' => true]);

        foreach (range(1, 4) as $number) {
            Barangay::query()->firstOrCreate(['municipality_id' => $town->id, 'name' => 'Demo Barangay '.$number]);
        }

        return [$town, $office];
    }

    /**
     * The gallery for MENRO Gloria: approved, featured, and waiting
     * clean-ups (Ana's with before and after photos), a MENRO update, a
     * barangay clean-up, missions that count clean-ups and event check-ins
     * instead of reports, an open photo contest, and a finished barangay
     * contest with its winners announced.
     *
     * @param  list<User>  $residents
     * @param  \Illuminate\Support\Collection<string, User>  $officials  keyed by barangay name
     */
    private function gallery(ChallengeService $challenges, ChallengeLifecycleService $lifecycle, Municipality $gloria, User $maria, User $joel, User $ana, array $residents, $officials): void
    {
        $gallery = app(GalleryService::class);
        $photo = fn (string $subject, string $variant = 'after') => $this->samplePhoto($subject, $variant, 'SAMPLE GALLERY PHOTO - DEMONSTRATION DATA - NOT A REAL PHOTO');
        $post = fn (User $author, array $attributes, string $subject, bool $before = false) => $gallery->create(
            $author,
            [
                'kind' => 'clean_up', 'author_type' => 'resident', 'municipality_id' => $gloria->id, 'barangay_id' => $author->barangay_id,
                'challenge_id' => null, 'caption' => null, 'location_name' => null, ...$attributes,
            ],
            [$photo($subject)],
            $before ? $photo($subject, 'before') : null,
            isDemo: true,
        );
        $mission = fn (array $attributes) => tap($challenges->create([
            'scope' => 'municipality', 'municipality_id' => $gloria->id, 'requires_enrollment' => false, 'scoring_method' => 'goal_completion', ...$attributes,
        ], [], [], $maria, true), fn (Challenge $challenge) => $lifecycle->apply($challenge, 'publish', $maria));

        // Missions that count something other than reports (created first so approvals count).
        $mission([
            'title' => 'Clean-Up Month', 'description' => 'Clean a spot in your barangay and share it in the gallery. Two clean-ups that MENRO approves complete the mission.',
            'instructions' => 'Post a clean-up with an after photo, and a before photo if you have one.', 'type' => 'time_bound_mission',
            'starts_at' => $this->now->subDays(3), 'ends_at' => $this->now->addDays(27), 'metric' => 'approved_cleanups', 'target_value' => 2, 'reward_points' => 40,
        ]);
        $mission([
            'title' => 'Bayanihan Regular', 'description' => 'Join two MENRO eco events. Attendance counts when MENRO staff scan your ticket.',
            'instructions' => 'Register for upcoming clean-ups and tree planting, then show your ticket at the event.', 'type' => 'community_participation',
            'starts_at' => $this->now->subDays(2), 'ends_at' => $this->now->addDays(45), 'metric' => 'events_attended', 'target_value' => 2, 'reward_points' => 30,
        ]);

        $canal = $post($ana, ['title' => 'Cleared the drainage canal near the chapel', 'caption' => 'Our street spent Saturday morning clearing plastic from the canal. Eight sacks, sorted for recycling.', 'location_name' => 'Drainage canal beside the chapel'], 'clean-up', before: true);
        $gallery->review($canal, 'approve', $maria);
        $gallery->review($canal, 'feature', $maria);

        foreach ([[0, 'Picked up litter along the river trail'], [1, 'Weeded and swept the plaza garden'], [2, 'Cleared bottles from the shoreline']] as [$index, $title]) {
            $gallery->review($post($residents[$index], ['title' => $title], 'clean-up'), 'approve', $maria);
        }
        $post($residents[3], ['title' => 'Collected plastic from the school grounds', 'caption' => 'Waiting for MENRO review.'], 'clean-up');

        $post($joel, ['author_type' => 'menro', 'title' => 'MENRO crew cleared the illegal dumpsite on the coastal road', 'caption' => 'Reported by residents last week; the site is now fenced and signposted.', 'location_name' => 'Coastal road, km 3'], 'illegal-dumping', before: true);

        $maligaya = $officials->get('Maligaya');
        $gallery->review($post($maligaya, ['author_type' => 'barangay', 'barangay_id' => $maligaya->barangay_id, 'title' => 'Barangay clean-up day along the main road'], 'clean-up'), 'approve', $maria);

        // An open photo contest for residents.
        $street = $mission([
            'title' => 'Cleanest Street Photo Contest', 'description' => 'Show us the cleanest street in Gloria. MENRO picks three winners when the contest ends.',
            'instructions' => 'Submit one photo of a street you keep clean. Photos only; no people in the frame, please.', 'type' => 'photo_contest',
            'starts_at' => $this->now->subDays(5), 'ends_at' => $this->now->addDays(16), 'metric' => 'contest_entries', 'scoring_method' => 'judged',
            'target_value' => 1, 'reward_points' => 75, 'max_rewarded_participants' => 3, 'entry_limit' => 1,
        ]);

        foreach ([[4, 'Rizal Street at sunrise'], [5, 'Our lane after the morning sweep'], [6, 'Flower-lined path to the market']] as [$index, $title]) {
            $entry = $post($residents[$index], ['kind' => 'contest_entry', 'challenge_id' => $street->id, 'title' => $title], 'street');
            $gallery->review($entry, 'approve', $maria);

            foreach (array_slice([$ana, ...$residents], 0, 2 + $index % 3) as $fan) {
                if ($fan->id !== $entry->user_id) {
                    $gallery->cheer($entry, $fan, true);
                }
            }
        }

        // A barangay contest that has ended, with its winners announced.
        $grounds = $mission([
            'title' => 'Cleanest Barangay Grounds', 'description' => 'Barangays show their cleanest public grounds. Barangay accounts submit one photo each.',
            'instructions' => 'Barangay officials: submit one photo of your barangay hall or plaza grounds.', 'type' => 'photo_contest',
            'starts_at' => $this->now->subDays(30), 'ends_at' => $this->now->addDays(1), 'metric' => 'contest_entries', 'scoring_method' => 'judged',
            'target_value' => 1, 'reward_points' => 50, 'max_rewarded_participants' => 3, 'entry_limit' => 1, 'entrant_type' => 'barangay',
        ]);
        $entries = $officials->map(function (User $official, string $name) use ($post, $gallery, $grounds, $maria) {
            $entry = $post($official, ['kind' => 'contest_entry', 'author_type' => 'barangay', 'challenge_id' => $grounds->id, 'title' => "Barangay {$name} plaza grounds"], 'plaza');
            $gallery->review($entry, 'approve', $maria);

            return $entry->id;
        });
        $lifecycle->apply($grounds, 'complete', $maria);
        app(ContestService::class)->announceWinners($grounds, array_values([$entries['Malamig'], $entries['Maligaya'], $entries['Agos']]), $maria);
    }

    /**
     * Generated placeholder image labelled as sample evidence. Not a
     * photograph of a real site.
     */
    private function samplePhoto(string $categorySlug, string $variant, string $label = 'SAMPLE EVIDENCE - DEMONSTRATION DATA - NOT A REAL PHOTO'): UploadedFile
    {
        $image = imagecreatetruecolor(960, 640);

        if (! $image instanceof GdImage) {
            throw new RuntimeException('GD could not create a sample image.');
        }

        $palette = $variant === 'after'
            ? [[78, 124, 98], [120, 160, 120], [196, 214, 190]]
            : [[96, 104, 78], [140, 128, 96], [176, 160, 132]];

        [$base, $mid, $light] = array_map(fn (array $rgb) => (int) imagecolorallocate($image, $rgb[0], $rgb[1], $rgb[2]), $palette);
        imagefilledrectangle($image, 0, 0, 960, 640, $base);
        imagefilledrectangle($image, 0, 0, 960, 230, $light);

        for ($shape = 0; $shape < ($variant === 'after' ? 6 : 26); $shape++) {
            $x = mt_rand(40, 900);
            $y = mt_rand(300, 600);
            imagefilledellipse($image, $x, $y, mt_rand(30, 120), mt_rand(20, 70), $variant === 'after' ? $mid : (int) imagecolorallocate($image, mt_rand(150, 230), mt_rand(150, 230), mt_rand(150, 230)));
        }

        $banner = (int) imagecolorallocate($image, 16, 61, 48);
        $white = (int) imagecolorallocate($image, 255, 255, 255);
        imagefilledrectangle($image, 0, 560, 960, 640, $banner);
        imagestring($image, 5, 70, 572, $label, $white);
        imagestring($image, 4, 70, 600, strtoupper(str_replace('-', ' ', $categorySlug)).' / '.strtoupper($variant), $white);

        $path = tempnam(sys_get_temp_dir(), 'ecomap-demo-');

        if ($path === false) {
            throw new RuntimeException('Could not create a temporary file for sample evidence.');
        }

        imagejpeg($image, $path, 80);
        imagedestroy($image);
        $this->temporaryFiles[] = $path;

        return new UploadedFile($path, "sample-{$variant}.jpg", 'image/jpeg', null, true);
    }

    /**
     * MENRO Gloria's rewards catalog, from an entry-level eco-bag to a
     * guided mangrove tour for Forest Guardians. Ana redeems what her
     * balance allows; Joel hands the first one over.
     */
    private function rewards(RewardService $rewards, Municipality $gloria, User $maria, User $joel, User $ana): void
    {
        $office = 'MENRO office, Gloria Municipal Hall, Monday to Friday, 8 AM to 5 PM. Bring a valid ID.';
        $catalog = collect([
            ['title' => 'Reusable eco-bag', 'kind' => 'eco_goods', 'cost' => 80, 'min_level' => 1, 'stock' => 100, 'description' => 'A sturdy woven bag for the market, so you can say no to plastic.'],
            ['title' => 'Narra seedling', 'kind' => 'plants', 'cost' => 150, 'min_level' => 2, 'stock' => 60, 'per_user_limit' => 3, 'description' => 'A native hardwood seedling from the MENRO nursery for your yard or barangay plaza.', 'claim_instructions' => 'MENRO nursery behind the Municipal Hall, weekdays 8 AM to 4 PM.'],
            ['title' => 'Certificate of Environmental Stewardship', 'kind' => 'certificate', 'cost' => 300, 'min_level' => 3, 'stock' => null, 'description' => 'Signed by the Municipal Environment and Natural Resources Officer, recognizing your contributions.'],
            ['title' => 'Guided mangrove eco-tour', 'kind' => 'experience', 'cost' => 600, 'min_level' => 5, 'stock' => 10, 'description' => 'A morning boat tour of the Maligaya mangrove reforestation site with MENRO foresters.'],
        ])->map(fn (array $reward) => $rewards->create([
            'municipality_id' => $gloria->id,
            'claim_instructions' => $office,
            'per_user_limit' => 1,
            'is_active' => true,
            ...$reward,
        ], $maria));

        $redeemed = [];

        foreach ($catalog as $reward) {
            try {
                $redeemed[] = $rewards->redeem($reward, $ana);
            } catch (ValidationException) {
                // Not enough points or not yet at the level: stays locked for Ana.
            }
        }

        if ($redeemed !== []) {
            $rewards->claim($redeemed[0], $joel);
        }
    }

    private function cleanup(): void
    {
        foreach ($this->temporaryFiles as $path) {
            if (is_file($path)) {
                @unlink($path);
            }
        }

        $this->temporaryFiles = [];
    }
}
