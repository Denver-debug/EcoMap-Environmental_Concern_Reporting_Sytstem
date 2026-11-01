<?php

namespace App\Http\Controllers\Api\V1\Admin;

use App\Http\Controllers\Controller;
use App\Http\Resources\V1\BarangayResource;
use App\Models\Barangay;
use App\Models\Municipality;
use App\Models\User;
use App\Services\ActivityLogger;
use App\Services\GeoLocator;
use App\Services\Jurisdiction;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use InvalidArgumentException;

/**
 * Barangay management for system administrators and the municipality's
 * MENRO administrators. Barangays are deactivated, never deleted, so
 * historical reports keep their location.
 */
class BarangayController extends Controller
{
    public function __construct(private readonly Jurisdiction $jurisdiction) {}

    public function index(Request $request, Municipality $municipality): AnonymousResourceCollection
    {
        $this->authorizeMunicipality($request, $municipality->id);

        return BarangayResource::collection(
            $municipality->barangays()->withCount('concerns')->orderBy('name')->get(),
        );
    }

    /**
     * Add one barangay or a list of names. Existing names are skipped.
     */
    public function store(Request $request, Municipality $municipality, ActivityLogger $activity): JsonResponse
    {
        $this->authorizeMunicipality($request, $municipality->id);

        $validated = $request->validate([
            'names' => ['required', 'array', 'min:1', 'max:200'],
            'names.*' => ['required', 'string', 'max:120'],
        ]);

        $existing = $municipality->barangays()->pluck('name')->map(fn ($name) => mb_strtolower((string) $name))->all();
        $created = [];

        foreach (array_unique(array_map('trim', $validated['names'])) as $name) {
            if ($name === '' || in_array(mb_strtolower($name), $existing, true)) {
                continue;
            }

            $created[] = Barangay::query()->create(['municipality_id' => $municipality->id, 'name' => $name]);
            $existing[] = mb_strtolower($name);
        }

        /** @var User $actor */
        $actor = $request->user();
        $activity->log('barangay.created', $municipality, ['count' => count($created)], $actor, $municipality->id);

        return response()->json(['data' => BarangayResource::collection($created), 'meta' => ['created' => count($created)]], 201);
    }

    public function update(Request $request, Barangay $barangay, GeoLocator $geo, ActivityLogger $activity): BarangayResource
    {
        $this->authorizeMunicipality($request, $barangay->municipality_id);

        $validated = $request->validate([
            'name' => ['required', 'string', 'max:120', Rule::unique('barangays', 'name')->where('municipality_id', $barangay->municipality_id)->ignore($barangay->id)],
            'psgc_code' => ['nullable', 'string', 'max:20', Rule::unique('barangays', 'psgc_code')->ignore($barangay->id)],
            'centroid_lat' => ['nullable', 'numeric', 'between:-90,90', 'required_with:centroid_lng'],
            'centroid_lng' => ['nullable', 'numeric', 'between:-180,180', 'required_with:centroid_lat'],
            'is_active' => ['required', 'boolean'],
            'boundary_geojson' => ['nullable', 'string', 'max:2000000'],
        ]);

        if (filled($validated['boundary_geojson'] ?? null)) {
            try {
                $validated['boundary_geojson'] = $geo->normalizeBoundary((string) $validated['boundary_geojson']);
            } catch (InvalidArgumentException $exception) {
                throw ValidationException::withMessages(['boundary_geojson' => $exception->getMessage()]);
            }
        }

        $barangay->fill($validated);
        $changed = array_keys($barangay->getDirty());
        $barangay->save();

        /** @var User $actor */
        $actor = $request->user();
        $activity->log('barangay.updated', $barangay, ['fields' => $changed], $actor, $barangay->municipality_id);

        return new BarangayResource($barangay->loadCount('concerns'));
    }

    private function authorizeMunicipality(Request $request, int $municipalityId): void
    {
        /** @var User $user */
        $user = $request->user();

        abort_unless($this->jurisdiction->managesMunicipality($user, $municipalityId), 403, 'You do not manage this municipality.');
    }
}
