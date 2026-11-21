<?php

namespace Database\Seeders;

use App\Enums\BadgeCriteria;
use App\Models\Badge;
use Illuminate\Database\Seeder;

/**
 * Starter badges with server-validated criteria. Existing rows are left
 * untouched so administrator changes survive re-seeding.
 */
class BadgeSeeder extends Seeder
{
    public function run(): void
    {
        $badges = [
            ['slug' => 'first-verified-report', 'name' => 'First Verified Report', 'icon' => 'badge-check', 'criteria_type' => BadgeCriteria::VerifiedReports, 'threshold' => 1, 'description' => 'Your first report was verified by MENRO.'],
            ['slug' => 'consistent-contributor', 'name' => 'Consistent Contributor', 'icon' => 'calendar-check', 'criteria_type' => BadgeCriteria::VerifiedReports, 'threshold' => 5, 'description' => 'Five of your reports were verified by MENRO.'],
            ['slug' => 'environmental-champion', 'name' => 'Environmental Champion', 'icon' => 'trophy', 'criteria_type' => BadgeCriteria::VerifiedReports, 'threshold' => 15, 'description' => 'Fifteen of your reports were verified by MENRO.'],
            ['slug' => 'challenge-finisher', 'name' => 'Challenge Finisher', 'icon' => 'flag', 'criteria_type' => BadgeCriteria::ChallengesCompleted, 'threshold' => 1, 'description' => 'You completed an EcoMap challenge or mission.'],
            ['slug' => 'bayanihan-volunteer', 'name' => 'Bayanihan Volunteer', 'icon' => 'leaf', 'criteria_type' => BadgeCriteria::EventsAttended, 'threshold' => 1, 'description' => 'You joined your first MENRO eco event.'],
            ['slug' => 'community-steward', 'name' => 'Community Steward', 'icon' => 'trees', 'criteria_type' => BadgeCriteria::EventsAttended, 'threshold' => 5, 'description' => 'You joined five MENRO eco events.'],
            ['slug' => 'clean-up-starter', 'name' => 'Clean-Up Starter', 'icon' => 'sparkles', 'criteria_type' => BadgeCriteria::CleanupsApproved, 'threshold' => 1, 'description' => 'MENRO approved your first clean-up post.'],
            ['slug' => 'clean-up-hero', 'name' => 'Clean-Up Hero', 'icon' => 'hand-heart', 'criteria_type' => BadgeCriteria::CleanupsApproved, 'threshold' => 10, 'description' => 'MENRO approved ten of your clean-up posts.'],
            ['slug' => 'eco-lens', 'name' => 'Eco Lens', 'icon' => 'camera', 'criteria_type' => BadgeCriteria::ContestWins, 'threshold' => 1, 'description' => 'Your photo won a place in an EcoMap photo contest.'],
        ];

        foreach ($badges as $badge) {
            Badge::query()->firstOrCreate(['slug' => $badge['slug']], [...$badge, 'is_active' => true]);
        }
    }
}
