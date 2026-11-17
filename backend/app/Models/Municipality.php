<?php

namespace App\Models;

use Carbon\CarbonImmutable;
use Database\Factories\MunicipalityFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Attributes\Scope;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

/**
 * @property int $id
 * @property int $province_id
 * @property int|null $district_id
 * @property string $name
 * @property string $slug
 * @property string|null $psgc_code
 * @property string $timezone
 * @property string|null $center_lat
 * @property string|null $center_lng
 * @property int $default_zoom
 * @property string|null $boundary_geojson
 * @property string|null $boundary_source
 * @property bool $boundary_verified
 * @property bool $is_active
 * @property bool $is_demo
 * @property CarbonImmutable|null $onboarded_at
 * @property CarbonImmutable|null $created_at
 * @property CarbonImmutable|null $updated_at
 * @property-read Province $province
 * @property-read District|null $district
 * @property-read MenroOffice|null $office
 */
#[Fillable([
    'province_id', 'district_id', 'name', 'slug', 'psgc_code', 'timezone',
    'center_lat', 'center_lng', 'default_zoom', 'boundary_geojson', 'boundary_source',
    'boundary_verified', 'is_active', 'is_demo', 'onboarded_at',
])]
#[Hidden(['boundary_geojson'])]
class Municipality extends Model
{
    /** @use HasFactory<MunicipalityFactory> */
    use HasFactory;

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'center_lat' => 'decimal:7',
            'center_lng' => 'decimal:7',
            'default_zoom' => 'integer',
            'boundary_verified' => 'boolean',
            'is_active' => 'boolean',
            'is_demo' => 'boolean',
            'onboarded_at' => 'datetime',
        ];
    }

    /**
     * Every column except the boundary geometry, which can be several
     * megabytes. Adds a `has_boundary` flag so resources can still report
     * whether a boundary is configured. Use wherever the geometry is not shown.
     *
     * @param  Builder<self>  $query
     */
    #[Scope]
    protected function withoutBoundary(Builder $query): void
    {
        $query->select($query->qualifyColumns([
            'id', 'province_id', 'district_id', 'name', 'slug', 'psgc_code', 'timezone',
            'center_lat', 'center_lng', 'default_zoom', 'boundary_source', 'boundary_verified',
            'is_active', 'is_demo', 'onboarded_at', 'created_at', 'updated_at',
        ]))->selectRaw("CASE WHEN municipalities.boundary_geojson IS NULL OR municipalities.boundary_geojson = '' THEN 0 ELSE 1 END AS has_boundary");
    }

    /**
     * @param  Builder<self>  $query
     */
    #[Scope]
    protected function active(Builder $query): void
    {
        $query->where('is_active', true);
    }

    /**
     * @return BelongsTo<Province, $this>
     */
    public function province(): BelongsTo
    {
        return $this->belongsTo(Province::class);
    }

    /**
     * @return BelongsTo<District, $this>
     */
    public function district(): BelongsTo
    {
        return $this->belongsTo(District::class);
    }

    /**
     * @return HasOne<MenroOffice, $this>
     */
    public function office(): HasOne
    {
        return $this->hasOne(MenroOffice::class);
    }

    /**
     * @return HasMany<Barangay, $this>
     */
    public function barangays(): HasMany
    {
        return $this->hasMany(Barangay::class);
    }

    /**
     * @return HasMany<EnvironmentalConcern, $this>
     */
    public function concerns(): HasMany
    {
        return $this->hasMany(EnvironmentalConcern::class);
    }

    /**
     * @return HasMany<Challenge, $this>
     */
    public function challenges(): HasMany
    {
        return $this->hasMany(Challenge::class);
    }

    public function hasMapCenter(): bool
    {
        return $this->center_lat !== null && $this->center_lng !== null;
    }

    /**
     * Whether a boundary is configured, without needing the geometry when the
     * model was loaded through {@see self::withoutBoundary()}.
     */
    public function hasBoundary(): bool
    {
        if (array_key_exists('has_boundary', $this->attributes)) {
            return (bool) $this->attributes['has_boundary'];
        }

        return $this->boundary_geojson !== null && $this->boundary_geojson !== '';
    }

    /**
     * Decoded boundary geometry, or null when none is configured.
     *
     * @return array<string, mixed>|null
     */
    public function boundary(): ?array
    {
        if ($this->boundary_geojson === null || $this->boundary_geojson === '') {
            return null;
        }

        $decoded = json_decode($this->boundary_geojson, true);

        return is_array($decoded) ? $decoded : null;
    }
}
