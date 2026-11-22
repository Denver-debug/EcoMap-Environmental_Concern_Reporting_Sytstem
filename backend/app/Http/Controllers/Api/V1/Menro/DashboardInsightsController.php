<?php

namespace App\Http\Controllers\Api\V1\Menro;

use App\Http\Controllers\Api\V1\ApiController;
use App\Http\Controllers\Concerns\ResolvesMunicipality;
use App\Models\EnvironmentalConcern;
use App\Models\User;
use App\Permissions\V1\Abilities;
use App\Services\AnalyticsService;
use App\Services\Jurisdiction;
use App\Services\OfficeDirectory;
use Carbon\CarbonImmutable;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * @group MENRO
 *
 * Trends and workload for the MENRO dashboard, loaded separately from the
 * dashboard so its counts are not held up by the longer queries. Same scope
 * as the dashboard: administrators see their municipality, staff their own
 * assignments. Staff workload is only returned to administrators.
 */
class DashboardInsightsController extends ApiController
{
    use ResolvesMunicipality;

    public function __invoke(Request $request, Jurisdiction $jurisdiction, AnalyticsService $analytics, OfficeDirectory $directory): JsonResponse
    {
        $this->authorize(Abilities::AccessMenro);
        $request->validate(['municipality_id' => ['nullable', 'integer']]);

        /** @var User $user */
        $user = $request->user();
        $municipality = $this->resolveMunicipality($request, $jurisdiction->officeMunicipalityIds($user));
        $timezone = $municipality->timezone;
        $managing = $jurisdiction->managesMunicipality($user, $municipality->id);

        $scope = EnvironmentalConcern::query()->visibleTo($user)->where('municipality_id', $municipality->id);
        $now = CarbonImmutable::now();
        $yearStart = CarbonImmutable::now($timezone)->subMonths(11)->startOfMonth()->utc();
        $quarterStart = $now->subDays(90);

        return response()->json(['data' => [
            'period' => ['from' => $yearStart->toIso8601String(), 'to' => $now->toIso8601String()],
            'month_to_date' => $analytics->monthToDate($scope, $timezone),
            'monthly' => $analytics->monthlyTrend($scope, $yearStart, $now, $timezone),
            'response_trend' => $analytics->responseTimeTrend($scope, $yearStart, $now, $timezone),
            'verification_compliance' => $analytics->verificationCompliance($scope, $quarterStart, $now),
            'aging' => $analytics->openAging($scope),
            'category_shift' => $analytics->categoryShift($scope, 30),
            'top_barangays' => array_values(array_slice(array_filter(
                $analytics->byBarangay((clone $scope)->where('submitted_at', '>=', $quarterStart), $municipality->id),
                fn (array $row) => $row['count'] > 0,
            ), 0, 8)),
            'workload' => $managing ? $analytics->workload($scope, $directory->assignable($municipality->id)) : null,
        ]]);
    }
}
