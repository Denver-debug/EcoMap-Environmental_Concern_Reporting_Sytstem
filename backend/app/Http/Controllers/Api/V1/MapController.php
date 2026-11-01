<?php

namespace App\Http\Controllers\Api\V1;

use App\Enums\ConcernStatus;
use App\Enums\PointEvent;
use App\Http\Controllers\Concerns\ResolvesMunicipality;
use App\Http\Controllers\Controller;
use App\Http\Filters\V1\ConcernFilter;
use App\Http\Resources\V1\MunicipalityResource;
use App\Http\Resources\V1\StatusPresenter;
use App\Models\Barangay;
use App\Models\EnvironmentalConcern;
use App\Models\Municipality;
use App\Models\User;
use App\Services\Jurisdiction;
use App\Services\PointLedger;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;

/**
 * GIS data. The community map shows public-safe markers only; the MENRO map
 * shows every report the user may manage, with exact coordinates.
 */
class MapController extends Controller
{
    use ResolvesMunicipality;

    /**
     * Columns a marker needs. Descriptions and other text stay out of map
     * queries, which can return up to ecomap.map.marker_limit rows.
     *
     * @var list<string>
     */
    private const MARKER_COLUMNS = [
        'id', 'reference', 'reporter_id', 'concern_category_id', 'barangay_id',
        'status', 'latitude', 'longitude', 'submitted_at', 'is_demo',
    ];

    /**
     * Map configuration: center, zoom, boundary, and barangays. Boundaries are
     * flagged when they are illustrative rather than verified.
     */
    public function municipality(Municipality $municipality, PointLedger $ledger): JsonResponse
    {
        abort_unless($municipality->is_active, 404);

        $barangays = $municipality->barangays()->active()->orderBy('name')->get()->map(fn (Barangay $barangay) => [
            'id' => $barangay->id,
            'name' => $barangay->name,
            'centroid' => $barangay->centroid_lat !== null ? ['lat' => (float) $barangay->centroid_lat, 'lng' => (float) $barangay->centroid_lng] : null,
            'boundary' => $barangay->boundary(),
        ]);

        return response()->json(['data' => [
            ...(new MunicipalityResource($municipality->load(['province', 'district', 'office'])))->resolve(),
            'boundary' => $municipality->boundary(),
            'barangays' => $barangays->values(),
            // Shown on the report form: points are credited only after verification.
            'verification_points' => $ledger->pointsFor(PointEvent::ReportVerified, $municipality->id),
        ]]);
    }

    /**
     * Community map markers: reports that MENRO verified, with coordinates
     * rounded for privacy, plus the viewer's own reports in any status.
     * Reporter identity, descriptions, and evidence are never included.
     */
    public function concerns(Request $request, ConcernFilter $filters): JsonResponse
    {
        $request->validate([...$filters->rules(), ...ConcernFilter::bboxRules(), 'mine' => ['nullable', 'boolean']]);

        /** @var User $user */
        $user = $request->user();
        $municipality = $this->resolveCommunityMunicipality($request, $user);
        $precision = (int) config('ecomap.public_map_precision', 3);
        $publicStatuses = array_map(fn (ConcernStatus $status) => $status->value, ConcernStatus::publicStatuses());

        $query = EnvironmentalConcern::query()
            ->where('municipality_id', $municipality->id)
            ->where(fn (Builder $visible) => $visible
                ->where('reporter_id', $user->id)
                ->when(! $request->boolean('mine'), fn (Builder $public) => $public->orWhereIn('status', $publicStatuses)))
            ->with(['category:id,name,slug,color', 'barangay:id,name']);

        $query->filter($filters->withoutSorting());
        ConcernFilter::bbox($query, $request->input('bbox'), $precision);

        $rows = $query->latest('submitted_at')->limit($this->markerLimit() + 1)->get(self::MARKER_COLUMNS);

        $markers = $rows->take($this->markerLimit())->map(function (EnvironmentalConcern $concern) use ($user, $precision) {
            $mine = $concern->reporter_id === $user->id;

            return [
                'id' => $mine ? $concern->id : null,
                'reference' => $concern->reference,
                'category' => $this->category($concern),
                'status' => StatusPresenter::concern($concern->status),
                'barangay' => $concern->barangay?->name,
                'lat' => $mine ? (float) $concern->latitude : round((float) $concern->latitude, $precision),
                'lng' => $mine ? (float) $concern->longitude : round((float) $concern->longitude, $precision),
                'approximate' => ! $mine,
                'submitted_on' => $concern->submitted_at->toDateString(),
                'is_mine' => $mine,
                'is_demo' => $concern->is_demo,
            ];
        });

        return response()->json(['data' => $markers->values(), 'meta' => $this->meta($municipality, $markers->count(), $rows->count() > $this->markerLimit(), $markers->contains('is_demo', true))]);
    }

    /**
     * MENRO map: every report the user may open in the municipality.
     */
    public function staffConcerns(Request $request, Jurisdiction $jurisdiction, ConcernFilter $filters): JsonResponse
    {
        Gate::authorize('access-menro');
        $request->validate([...$filters->rules(), ...ConcernFilter::bboxRules()]);

        /** @var User $user */
        $user = $request->user();
        $municipality = $this->resolveMunicipality($request, $jurisdiction->officeMunicipalityIds($user));

        $query = EnvironmentalConcern::query()
            ->visibleTo($user)
            ->where('municipality_id', $municipality->id)
            ->with(['category:id,name,slug,color', 'barangay:id,name', 'assignee:id,name']);

        $query->filter($filters->withoutSorting());
        ConcernFilter::bbox($query, $request->input('bbox'));

        $rows = $query->latest('submitted_at')->limit($this->markerLimit() + 1)->get([...self::MARKER_COLUMNS, 'priority', 'assigned_to_id']);

        $markers = $rows->take($this->markerLimit())->map(fn (EnvironmentalConcern $concern) => [
            'id' => $concern->id,
            'reference' => $concern->reference,
            'category' => $this->category($concern),
            'status' => StatusPresenter::concern($concern->status),
            'priority' => $concern->priority->value,
            'barangay' => $concern->barangay?->name,
            'assignee' => $concern->assignee?->name,
            'lat' => (float) $concern->latitude,
            'lng' => (float) $concern->longitude,
            'approximate' => false,
            'submitted_on' => $concern->submitted_at->toDateString(),
            'is_demo' => $concern->is_demo,
        ]);

        return response()->json(['data' => $markers->values(), 'meta' => $this->meta($municipality, $markers->count(), $rows->count() > $this->markerLimit(), $markers->contains('is_demo', true))]);
    }

    /**
     * @return array{id: int, name: string, slug: string, color: string|null}
     */
    private function category(EnvironmentalConcern $concern): array
    {
        return [
            'id' => $concern->category->id,
            'name' => $concern->category->name,
            'slug' => $concern->category->slug,
            'color' => $concern->category->color,
        ];
    }

    /**
     * "truncated" means more reports matched than one response carries;
     * the map asks the user to zoom in or filter.
     *
     * @return array{municipality_id: int, count: int, limit: int, truncated: bool, contains_demo_data: bool}
     */
    private function meta(Municipality $municipality, int $count, bool $truncated, bool $containsDemoData): array
    {
        return [
            'municipality_id' => $municipality->id,
            'count' => $count,
            'limit' => $this->markerLimit(),
            'truncated' => $truncated,
            'contains_demo_data' => $containsDemoData,
        ];
    }

    private function markerLimit(): int
    {
        return max(1, (int) config('ecomap.map.marker_limit', 1000));
    }

    private function resolveCommunityMunicipality(Request $request, User $user): Municipality
    {
        $id = $request->filled('municipality_id')
            ? $request->integer('municipality_id')
            : ($user->municipality_id ?? Municipality::query()->where('slug', config('ecomap.default_municipality_slug'))->value('id'));

        $municipality = is_numeric($id) ? Municipality::query()->withoutBoundary()->active()->find((int) $id) : null;
        abort_if($municipality === null, 404, 'This municipality is not available on the map.');

        return $municipality;
    }
}
