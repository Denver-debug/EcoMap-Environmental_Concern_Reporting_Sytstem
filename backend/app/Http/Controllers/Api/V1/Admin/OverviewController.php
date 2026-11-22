<?php

namespace App\Http\Controllers\Api\V1\Admin;

use App\Enums\ChallengeStatus;
use App\Enums\RoleSlug;
use App\Enums\UserStatus;
use App\Http\Controllers\Api\V1\ApiController;
use App\Models\ActivityLog;
use App\Models\Challenge;
use App\Models\EnvironmentalConcern;
use App\Models\Municipality;
use App\Models\Role;
use App\Models\User;
use App\Permissions\V1\Abilities;
use App\Services\AnalyticsService;
use Carbon\CarbonImmutable;
use Illuminate\Http\JsonResponse;

/**
 * @group Administration
 *
 * Platform-wide aggregates for system administrators.
 */
class OverviewController extends ApiController
{
    /**
     * Platform-wide months are counted in Philippine time, as on the
     * district overview.
     */
    private const TIMEZONE = 'Asia/Manila';

    public function __invoke(AnalyticsService $analytics): JsonResponse
    {
        $this->authorize(Abilities::ManagePlatform);

        $from = CarbonImmutable::now(self::TIMEZONE)->subMonths(11)->startOfMonth()->utc();
        $to = CarbonImmutable::now();

        $roles = Role::query()->withCount('assignments')->get()->mapWithKeys(fn (Role $role) => [$role->slug->value => $role->assignments_count]);

        return response()->json(['data' => [
            'municipalities' => [
                'total' => Municipality::query()->count(),
                'active' => Municipality::query()->active()->count(),
            ],
            'users' => [
                'total' => User::query()->count(),
                'suspended' => User::query()->where('status', UserStatus::Suspended)->count(),
                'by_role' => array_map(fn (RoleSlug $slug) => [
                    'slug' => $slug->value,
                    'label' => $slug->label(),
                    'count' => (int) ($roles[$slug->value] ?? 0),
                ], RoleSlug::cases()),
            ],
            'reports' => $analytics->statusCounts(EnvironmentalConcern::query()),
            'month_to_date' => $analytics->monthToDate(EnvironmentalConcern::query(), self::TIMEZONE),
            'monthly' => $analytics->monthlyTrend(EnvironmentalConcern::query(), $from, $to, self::TIMEZONE),
            'registrations' => $analytics->monthlyCreated(User::query(), $from, $to, self::TIMEZONE),
            'by_category' => $analytics->byCategory(EnvironmentalConcern::query()->whereBetween('submitted_at', [$from, $to])),
            'response_times' => $analytics->responseTimes(EnvironmentalConcern::query()->whereBetween('submitted_at', [$from, $to])),
            'active_challenges' => Challenge::query()->where('status', ChallengeStatus::Active)->count(),
            'comparison' => $analytics->municipalityComparison(null, $from, $to),
            'recent_activity' => ActivityLog::query()->with(['actor:id,name', 'municipality:id,name'])->latest('created_at')->latest('id')->limit(10)->get()->map(fn (ActivityLog $log) => [
                'id' => $log->id,
                'action' => $log->action,
                'actor' => $log->actor?->name,
                'municipality' => $log->municipality?->name,
                'created_at' => $log->created_at->toIso8601String(),
            ])->values(),
        ]]);
    }
}
