<?php

namespace App\Http\Controllers\Api\V1\Menro;

use App\Enums\ConcernStatus;
use App\Http\Controllers\Api\V1\ApiController;
use App\Http\Controllers\Concerns\ResolvesMunicipality;
use App\Http\Resources\V1\ConcernSummaryResource;
use App\Http\Resources\V1\MunicipalityResource;
use App\Http\Resources\V1\StatusPresenter;
use App\Models\EnvironmentalConcern;
use App\Models\User;
use App\Permissions\V1\Abilities;
use App\Services\AnalyticsService;
use App\Services\Jurisdiction;
use Carbon\CarbonImmutable;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * @group MENRO
 *
 * MENRO overview. Administrators see their municipality; staff see the
 * statistics of their own workload.
 */
class DashboardController extends ApiController
{
    use ResolvesMunicipality;

    public function __invoke(Request $request, Jurisdiction $jurisdiction, AnalyticsService $analytics): JsonResponse
    {
        $this->authorize(Abilities::AccessMenro);
        $request->validate(['municipality_id' => ['nullable', 'integer']]);

        /** @var User $user */
        $user = $request->user();
        $municipality = $this->resolveMunicipality($request, $jurisdiction->officeMunicipalityIds($user));

        $scope = EnvironmentalConcern::query()->visibleTo($user)->where('municipality_id', $municipality->id);
        $monthStart = CarbonImmutable::now($municipality->timezone)->startOfMonth()->utc();
        $counts = $analytics->statusCounts($scope);

        // The dashboard shows no photos, so evidence is not loaded; responses
        // are needed only for their timestamps in attentionReasons().
        $attention = (clone $scope)
            ->needsAttention()
            ->with(['category', 'barangay:id,name', 'assignee:id,name', 'reporter:id,name', 'currentAssignment', 'responses:id,environmental_concern_id,responded_at', 'openFollowUp'])
            ->orderByRaw("CASE WHEN priority = 'high' THEN 0 ELSE 1 END")
            ->orderBy('submitted_at')
            ->limit(6)
            ->get();

        return response()->json(['data' => [
            'municipality' => (new MunicipalityResource($municipality))->resolve($request),
            'scope' => $jurisdiction->managesMunicipality($user, $municipality->id) ? 'municipality' : 'assigned',
            'stats' => [
                ...$counts,
                'this_month' => (clone $scope)->where('submitted_at', '>=', $monthStart)->count(),
                'needs_attention' => (clone $scope)->needsAttention()->count(),
            ],
            'needs_attention' => $attention->map(fn (EnvironmentalConcern $concern) => [
                ...(new ConcernSummaryResource($concern))->resolve($request),
                'reasons' => $concern->attentionReasons(),
                'target_date' => $concern->currentAssignment?->target_date?->toDateString(),
            ])->values(),
            'by_category' => $analytics->byCategory($scope),
            'by_status' => $analytics->byStatus($scope, $counts),
            'recent' => ConcernSummaryResource::collection(
                (clone $scope)->with(['category', 'barangay:id,name', 'assignee:id,name', 'reporter:id,name'])->latest('submitted_at')->latest('id')->limit(8)->get(),
            )->resolve($request),
            'status_legend' => array_map(fn (ConcernStatus $status) => StatusPresenter::concern($status), ConcernStatus::cases()),
            'contains_demo_data' => $analytics->containsDemoData($scope),
        ]]);
    }
}
