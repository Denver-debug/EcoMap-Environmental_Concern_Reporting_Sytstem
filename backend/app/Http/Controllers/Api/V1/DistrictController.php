<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Concerns\ResolvesMunicipality;
use App\Models\EnvironmentalConcern;
use App\Models\User;
use App\Permissions\V1\Abilities;
use App\Services\AnalyticsService;
use App\Services\Jurisdiction;
use Carbon\CarbonImmutable;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * @group District Overview
 *
 * Aggregate comparison of municipalities for district and system
 * administrators. Contains no reporter information or internal notes.
 */
class DistrictController extends ApiController
{
    use ResolvesMunicipality;

    public function overview(Request $request, Jurisdiction $jurisdiction, AnalyticsService $analytics): JsonResponse
    {
        $this->authorize(Abilities::ViewDistrict);
        $request->validate([
            'from' => ['nullable', 'date'],
            'to' => ['nullable', 'date', 'after_or_equal:from'],
        ]);

        /** @var User $user */
        $user = $request->user();
        [$from, $to] = $this->reportingPeriod($request, 'Asia/Manila', 12);

        $municipalityIds = $jurisdiction->analyticsMunicipalityIds($user);
        $rows = $analytics->municipalityComparison($municipalityIds, $from, $to);
        $reports = EnvironmentalConcern::query();
        $jurisdiction->restrictToMunicipalities($reports, $municipalityIds);
        $sum = fn (string $key) => array_sum(array_map(fn (array $row) => (int) $row[$key], $rows));

        return response()->json(['data' => [
            'period' => ['from' => $from->toIso8601String(), 'to' => $to->toIso8601String()],
            'generated_at' => CarbonImmutable::now()->toIso8601String(),
            'totals' => [
                'municipalities' => count($rows),
                'onboarded' => count(array_filter($rows, fn (array $row) => $row['onboarded'])),
                'total' => $sum('total'),
                'pending_verification' => $sum('pending_verification'),
                'ongoing' => $sum('ongoing'),
                'resolved' => $sum('resolved'),
                'participants' => $sum('participants'),
            ],
            'monthly' => $analytics->monthlyTrend($reports, $from, $to, 'Asia/Manila'),
            'municipalities' => $rows,
        ]]);
    }
}
