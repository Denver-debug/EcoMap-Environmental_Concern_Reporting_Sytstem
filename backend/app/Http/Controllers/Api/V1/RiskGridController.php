<?php

namespace App\Http\Controllers\Api\V1;

use App\Enums\ConcernStatus;
use App\Http\Controllers\Concerns\ResolvesMunicipality;
use App\Http\Filters\V1\ConcernFilter;
use App\Models\EnvironmentalConcern;
use App\Models\Municipality;
use App\Models\User;
use App\Permissions\V1\Abilities;
use App\Services\Jurisdiction;
use App\Services\RiskGrid;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;

/**
 * @group Maps
 *
 * Environmental risk grid: reports scored per ~250 m cell for a choropleth
 * map. Each report adds 1, plus 1 while unresolved (plus 0.5 when MENRO
 * marked it high priority, staff view only). Levels: low below 2,
 * moderate from 2, high from 5, severe from 8. Cells are aggregates: they
 * carry counts, never report references, reporters, or descriptions.
 */
class RiskGridController extends ApiController
{
    use ResolvesMunicipality;

    /**
     * Public risk grid for the landing page: reports MENRO verified in the
     * last 12 months, with coordinates rounded as on the public map.
     *
     * @unauthenticated
     */
    public function public(string $municipality, RiskGrid $riskGrid): JsonResponse
    {
        $model = ctype_digit($municipality)
            ? Municipality::query()->withoutBoundary()->active()->find((int) $municipality)
            : null;

        abort_if($model === null, 404);

        $months = max(1, (int) config('ecomap.map.risk.public_period_months', 12));

        $payload = Cache::remember(
            "risk-grid:public:{$model->id}",
            max(1, (int) config('ecomap.map.risk.public_cache_seconds', 300)),
            function () use ($model, $months, $riskGrid) {
                $from = now()->subMonths($months)->startOfDay();
                $scope = $this->publicScope($model)->where('submitted_at', '>=', $from);
                $grid = $riskGrid->build($scope, $model, public: true);

                $grid['meta']['period'] = ['from' => $from->toDateString(), 'to' => now()->toDateString(), 'months' => $months];
                $grid['meta']['municipality'] = [
                    'id' => $model->id,
                    'name' => $model->name,
                    'center' => $model->hasMapCenter() ? ['lat' => (float) $model->center_lat, 'lng' => (float) $model->center_lng] : null,
                    'default_zoom' => $model->default_zoom,
                ];

                return $grid;
            },
        );

        return response()->json($payload);
    }

    /**
     * Community risk grid: reports MENRO verified in the resident's
     * municipality. The resident's own unverified reports are not counted.
     *
     * @queryParam municipality_id integer Defaults to the resident's municipality. Example: 1
     * @queryParam category_id integer Only one concern category. Example: 2
     * @queryParam barangay_id integer Only one barangay. Example: 5
     * @queryParam from date Reports submitted on or after this day. Example: 2026-01-01
     * @queryParam to date Reports submitted on or before this day. Example: 2026-10-31
     */
    public function community(Request $request, RiskGrid $riskGrid): JsonResponse
    {
        $request->validate([
            'municipality_id' => ['nullable', 'integer'],
            'category_id' => ['nullable', 'integer'],
            'barangay_id' => ['nullable', 'integer'],
            'from' => ['nullable', 'date'],
            'to' => ['nullable', 'date', 'after_or_equal:from'],
        ]);

        /** @var User $user */
        $user = $request->user();
        $municipality = $this->resolveCommunityMunicipality($request, $user);

        // Only these filters: residents cannot slice public cells by internal fields such as priority.
        $scope = $this->publicScope($municipality)
            ->when($request->filled('category_id'), fn (Builder $query) => $query->where('concern_category_id', $request->integer('category_id')))
            ->when($request->filled('barangay_id'), fn (Builder $query) => $query->where('barangay_id', $request->integer('barangay_id')))
            ->when($request->filled('from'), fn (Builder $query) => $query->where('submitted_at', '>=', $request->date('from')?->startOfDay()))
            ->when($request->filled('to'), fn (Builder $query) => $query->where('submitted_at', '<=', $request->date('to')?->endOfDay()));

        return response()->json($riskGrid->build($scope, $municipality, public: true));
    }

    /**
     * MENRO risk grid: every report the user may open in the municipality,
     * at exact positions, except rejected and duplicate reports.
     *
     * @queryParam municipality_id integer A municipality in the user's jurisdiction. Example: 1
     * @queryParam status string Report statuses, comma-separated. Example: verified,assigned
     * @queryParam category_id integer Only one concern category. Example: 2
     * @queryParam from date Reports submitted on or after this day. Example: 2026-01-01
     * @queryParam to date Reports submitted on or before this day. Example: 2026-10-31
     */
    public function staff(Request $request, Jurisdiction $jurisdiction, ConcernFilter $filters, RiskGrid $riskGrid): JsonResponse
    {
        $this->authorize(Abilities::AccessMenro);
        $request->validate($filters->rules());

        /** @var User $user */
        $user = $request->user();
        $municipality = $this->resolveMunicipality($request, $jurisdiction->officeMunicipalityIds($user));

        $scope = EnvironmentalConcern::query()
            ->visibleTo($user)
            ->where('municipality_id', $municipality->id)
            ->whereNotIn('status', [ConcernStatus::Rejected->value, ConcernStatus::Duplicate->value]);

        $scope->filter($filters->withoutSorting());

        return response()->json($riskGrid->build($scope, $municipality, public: false));
    }

    /**
     * @return Builder<EnvironmentalConcern>
     */
    private function publicScope(Municipality $municipality): Builder
    {
        return EnvironmentalConcern::query()
            ->where('municipality_id', $municipality->id)
            ->whereIn('status', array_map(fn (ConcernStatus $status) => $status->value, ConcernStatus::publicStatuses()));
    }
}
