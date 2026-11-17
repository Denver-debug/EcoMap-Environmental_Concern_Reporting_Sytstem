<?php

namespace App\Http\Controllers\Api\V1\Menro;

use App\Enums\ConcernStatus;
use App\Http\Controllers\Api\V1\ApiController;
use App\Http\Resources\V1\ConcernSummaryResource;
use App\Models\EnvironmentalConcern;
use App\Services\GeoLocator;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * @group MENRO
 *
 * Other reports near this one, to help spot duplicates while verifying.
 * Limited to the municipality's administrators, who already see every
 * report there; staff never learn of reports they are not assigned to.
 */
class ConcernNearbyController extends ApiController
{
    /**
     * Open and resolved reports from the same municipality within
     * ecomap.duplicates.radius_m, submitted within window_days of this one.
     * Same-category reports come first, then the closest.
     */
    public function __invoke(Request $request, EnvironmentalConcern $concern, GeoLocator $geo): JsonResponse
    {
        $this->ensureVisible($concern);
        $this->authorize('manage', $concern);

        $radius = (float) config('ecomap.duplicates.radius_m', 250);
        $days = (int) config('ecomap.duplicates.window_days', 90);
        $lat = (float) $concern->latitude;
        $lng = (float) $concern->longitude;

        // A box around the circle keeps the query on a few rows; the exact
        // distance is checked below.
        $latDelta = $radius / 111_320;
        $lngDelta = $latDelta / max(0.01, cos(deg2rad($lat)));

        $candidates = EnvironmentalConcern::query()
            ->where('municipality_id', $concern->municipality_id)
            ->whereKeyNot($concern->id)
            ->whereNotIn('status', [ConcernStatus::Rejected->value, ConcernStatus::Duplicate->value])
            ->whereBetween('submitted_at', [$concern->submitted_at->subDays($days), $concern->submitted_at->addDays($days)])
            ->whereBetween('latitude', [$lat - $latDelta, $lat + $latDelta])
            ->whereBetween('longitude', [$lng - $lngDelta, $lng + $lngDelta])
            ->with(['category', 'barangay:id,name', 'evidence'])
            ->get();

        $sameCategory = fn (EnvironmentalConcern $other) => $other->concern_category_id === $concern->concern_category_id;

        $nearby = $candidates
            ->map(fn (EnvironmentalConcern $other) => [
                'concern' => $other,
                'distance' => $geo->distanceKm($lat, $lng, (float) $other->latitude, (float) $other->longitude) * 1000,
            ])
            ->filter(fn (array $row) => $row['distance'] <= $radius)
            ->sortBy([
                fn (array $a, array $b) => $sameCategory($b['concern']) <=> $sameCategory($a['concern']),
                fn (array $a, array $b) => $a['distance'] <=> $b['distance'],
            ])
            ->take((int) config('ecomap.duplicates.limit', 8));

        return response()->json([
            'data' => $nearby->map(fn (array $row) => [
                ...(new ConcernSummaryResource($row['concern']))->resolve($request),
                'distance_m' => (int) round($row['distance']),
                'same_category' => $sameCategory($row['concern']),
            ])->values(),
            'meta' => ['radius_m' => (int) $radius, 'window_days' => $days],
        ]);
    }
}
