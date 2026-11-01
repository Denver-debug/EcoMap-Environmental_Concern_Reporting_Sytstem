<?php

namespace App\Http\Controllers\Api\V1\Admin;

use App\Http\Controllers\Controller;
use App\Http\Resources\V1\MunicipalityResource;
use App\Models\Barangay;
use App\Models\Municipality;
use App\Models\User;
use App\Services\ActivityLogger;
use App\Services\GeoLocator;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use InvalidArgumentException;

/**
 * Platform onboarding of municipalities and their MENRO offices. New
 * municipalities are configured entirely through data; no code changes.
 */
class MunicipalityController extends Controller
{
    public function index(Request $request): AnonymousResourceCollection
    {
        Gate::authorize('manage-platform');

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
    public function store(Request $request, ActivityLogger $activity): JsonResponse
    {
        Gate::authorize('manage-platform');
        $validated = $request->validate($this->rules($request));

        /** @var User $actor */
        $actor = $request->user();

        $municipality = DB::transaction(function () use ($validated, $request, $actor, $activity) {
            $municipality = Municipality::query()->create([
                ...$this->municipalityAttributes($validated),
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
        Gate::authorize('manage-platform');

        return new MunicipalityResource($municipality->load(['province', 'district', 'office'])->loadCount(['barangays', 'concerns']));
    }

    /**
     * Update configuration or activate/deactivate. Deactivation hides the
     * municipality from new activity but keeps every historical record.
     */
    public function update(Request $request, Municipality $municipality, ActivityLogger $activity): MunicipalityResource
    {
        Gate::authorize('manage-platform');
        $validated = $request->validate($this->rules($request, $municipality));

        /** @var User $actor */
        $actor = $request->user();

        DB::transaction(function () use ($validated, $request, $municipality, $actor, $activity) {
            $municipality->fill($this->municipalityAttributes($validated));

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
    public function updateBoundary(Request $request, Municipality $municipality, GeoLocator $geo, ActivityLogger $activity): MunicipalityResource
    {
        Gate::authorize('manage-platform');

        $validated = $request->validate([
            'geojson' => ['required_without:file', 'nullable', 'string', 'max:5000000'],
            'file' => ['required_without:geojson', 'nullable', 'file', 'max:5120', 'mimetypes:application/json,application/geo+json,text/plain'],
            'source' => ['required', 'string', 'max:255'],
            'verified' => ['required', 'boolean'],
        ]);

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
        Gate::authorize('manage-platform');

        $municipality->forceFill(['boundary_geojson' => null, 'boundary_source' => null, 'boundary_verified' => false])->save();

        /** @var User $actor */
        $actor = $request->user();
        $activity->log('municipality.boundary_removed', $municipality, [], $actor, $municipality->id);

        return new MunicipalityResource($municipality->load(['province', 'district', 'office']));
    }

    /**
     * @return array<string, mixed>
     */
    private function rules(Request $request, ?Municipality $municipality = null): array
    {
        return [
            'province_id' => ['required', 'integer', 'exists:provinces,id'],
            'district_id' => ['nullable', 'integer', Rule::exists('districts', 'id')->where('province_id', $request->integer('province_id'))],
            'name' => [
                'required', 'string', 'max:120',
                Rule::unique('municipalities', 'name')->where('province_id', $request->integer('province_id'))->ignore($municipality?->id),
            ],
            'psgc_code' => ['nullable', 'string', 'max:20', Rule::unique('municipalities', 'psgc_code')->ignore($municipality?->id)],
            'timezone' => ['required', 'timezone:all'],
            'center_lat' => ['nullable', 'numeric', 'between:-90,90', 'required_with:center_lng'],
            'center_lng' => ['nullable', 'numeric', 'between:-180,180', 'required_with:center_lat'],
            'default_zoom' => ['required', 'integer', 'between:5,18'],
            'is_active' => ['required', 'boolean'],
            'is_demo' => ['sometimes', 'boolean'],
            'office' => ['required', 'array'],
            'office.name' => ['required', 'string', 'max:160'],
            'office.email' => ['nullable', 'email', 'max:255'],
            'office.phone' => ['nullable', 'string', 'max:40'],
            'office.address' => ['nullable', 'string', 'max:255'],
            'barangays' => ['nullable', 'array', 'max:200'],
            'barangays.*' => ['string', 'max:120'],
        ];
    }

    /**
     * @param  array<string, mixed>  $validated
     * @return array<string, mixed>
     */
    private function municipalityAttributes(array $validated): array
    {
        return [
            'province_id' => $validated['province_id'],
            'district_id' => $validated['district_id'] ?? null,
            'name' => $validated['name'],
            'psgc_code' => $validated['psgc_code'] ?? null,
            'timezone' => $validated['timezone'],
            'center_lat' => $validated['center_lat'] ?? null,
            'center_lng' => $validated['center_lng'] ?? null,
            'default_zoom' => $validated['default_zoom'],
            'is_active' => (bool) $validated['is_active'],
            'is_demo' => (bool) ($validated['is_demo'] ?? false),
        ];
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
