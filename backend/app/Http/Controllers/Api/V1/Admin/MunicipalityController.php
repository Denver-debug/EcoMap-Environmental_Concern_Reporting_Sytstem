<?php

namespace App\Http\Controllers\Api\V1\Admin;

use App\Http\Controllers\Api\V1\ApiController;
use App\Http\Requests\Api\V1\Admin\ReplaceMunicipalityRequest;
use App\Http\Requests\Api\V1\Admin\StoreMunicipalityBoundaryRequest;
use App\Http\Requests\Api\V1\Admin\StoreMunicipalityRequest;
use App\Http\Resources\V1\MunicipalityResource;
use App\Models\Barangay;
use App\Models\Municipality;
use App\Models\User;
use App\Permissions\V1\Abilities;
use App\Services\ActivityLogger;
use App\Services\GeoLocator;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use InvalidArgumentException;

/**
 * @group Administration
 *
 * Platform onboarding of municipalities and their MENRO offices. New
 * municipalities are configured entirely through data; no code changes.
 */
class MunicipalityController extends ApiController
{
    public function index(Request $request): AnonymousResourceCollection
    {
        $this->authorize(Abilities::ManagePlatform);

        $municipalities = Municipality::query()
            ->withoutBoundary()
            ->with(['province', 'district', 'office'])
            ->withCount(['barangays', 'concerns'])
            ->when($request->filled('search'), fn ($query) => $query->where('name', 'like', '%'.addcslashes($request->string('search')->toString(), '%_\\').'%'))
            ->orderByDesc('is_active')
            ->orderBy('name')
            ->get();

        return MunicipalityResource::collection($municipalities);
    }

    /**
     * Onboard a municipality with its MENRO office and optional barangays in
     * one transaction.
     */
    public function store(StoreMunicipalityRequest $request, ActivityLogger $activity): JsonResponse
    {
        $validated = $request->validated();

        /** @var User $actor */
        $actor = $request->user();

        $municipality = DB::transaction(function () use ($validated, $request, $actor, $activity) {
            $municipality = Municipality::query()->create([
                ...$request->municipalityAttributes(),
                'slug' => $this->uniqueSlug($validated['name']),
                'onboarded_at' => $request->boolean('is_active') ? now() : null,
            ]);

            $municipality->office()->create([
                'name' => $validated['office']['name'],
                'email' => $validated['office']['email'] ?? null,
                'phone' => $validated['office']['phone'] ?? null,
                'address' => $validated['office']['address'] ?? null,
                'is_active' => true,
            ]);

            foreach (array_unique(array_map('trim', $validated['barangays'] ?? [])) as $name) {
                if ($name !== '') {
                    Barangay::query()->create(['municipality_id' => $municipality->id, 'name' => $name]);
                }
            }

            $activity->log('municipality.onboarded', $municipality, ['name' => $municipality->name], $actor, $municipality->id);

            return $municipality;
        });

        return (new MunicipalityResource($municipality->load(['province', 'district', 'office'])->loadCount(['barangays', 'concerns'])))
            ->response()
            ->setStatusCode(201);
    }

    public function show(Municipality $municipality): MunicipalityResource
    {
        $this->authorize(Abilities::ManagePlatform);

        return new MunicipalityResource($municipality->load(['province', 'district', 'office'])->loadCount(['barangays', 'concerns']));
    }

    /**
     * Update configuration or activate/deactivate. Deactivation hides the
     * municipality from new activity but keeps every historical record.
     */
    public function replace(ReplaceMunicipalityRequest $request, Municipality $municipality, ActivityLogger $activity): MunicipalityResource
    {
        $validated = $request->validated();

        /** @var User $actor */
        $actor = $request->user();

        DB::transaction(function () use ($validated, $request, $municipality, $actor, $activity) {
            $municipality->fill($request->municipalityAttributes());

            if ($request->boolean('is_active') && $municipality->onboarded_at === null) {
                $municipality->onboarded_at = now();
            }

            $changed = array_keys($municipality->getDirty());
            $municipality->save();

            $municipality->office()->updateOrCreate([], [
                'name' => $validated['office']['name'],
                'email' => $validated['office']['email'] ?? null,
                'phone' => $validated['office']['phone'] ?? null,
                'address' => $validated['office']['address'] ?? null,
            ]);

            $activity->log('municipality.updated', $municipality, ['fields' => $changed], $actor, $municipality->id);
        });

        return new MunicipalityResource($municipality->fresh(['province', 'district', 'office'])?->loadCount(['barangays', 'concerns']) ?? $municipality);
    }

    /**
     * Import a boundary as GeoJSON. Boundaries are marked unverified unless
     * the administrator confirms an official source.
     */
    public function updateBoundary(StoreMunicipalityBoundaryRequest $request, Municipality $municipality, GeoLocator $geo, ActivityLogger $activity): MunicipalityResource
    {
        $validated = $request->validated();

        $json = $request->hasFile('file')
            ? (string) file_get_contents((string) $request->file('file')?->getRealPath())
            : (string) $validated['geojson'];

        try {
            $normalized = $geo->normalizeBoundary($json);
        } catch (InvalidArgumentException $exception) {
            throw ValidationException::withMessages(['geojson' => $exception->getMessage()]);
        }

        $municipality->forceFill([
            'boundary_geojson' => $normalized,
            'boundary_source' => $validated['source'],
            'boundary_verified' => $request->boolean('verified'),
        ])->save();

        /** @var User $actor */
        $actor = $request->user();
        $activity->log('municipality.boundary_updated', $municipality, ['source' => $validated['source'], 'verified' => $request->boolean('verified')], $actor, $municipality->id);

        return new MunicipalityResource($municipality->load(['province', 'district', 'office']));
    }

    public function destroyBoundary(Request $request, Municipality $municipality, ActivityLogger $activity): MunicipalityResource
    {
        $this->authorize(Abilities::ManagePlatform);

        $municipality->forceFill(['boundary_geojson' => null, 'boundary_source' => null, 'boundary_verified' => false])->save();

        /** @var User $actor */
        $actor = $request->user();
        $activity->log('municipality.boundary_removed', $municipality, [], $actor, $municipality->id);

        return new MunicipalityResource($municipality->load(['province', 'district', 'office']));
    }

    private function uniqueSlug(string $name): string
    {
        $base = Str::slug($name) ?: 'municipality';
        $slug = $base;
        $suffix = 2;

        while (Municipality::query()->where('slug', $slug)->exists()) {
            $slug = $base.'-'.$suffix++;
        }

        return $slug;
    }
}
