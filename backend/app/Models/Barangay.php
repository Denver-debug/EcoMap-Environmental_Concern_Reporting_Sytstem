<?php

namespace App\Models;

use App\Enums\RoleSlug;
use Carbon\CarbonImmutable;
use Database\Factories\BarangayFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Attributes\Scope;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * @property int $id
 * @property int $municipality_id
 * @property string $name
 * @property string|null $psgc_code
 * @property string|null $centroid_lat
 * @property string|null $centroid_lng
 * @property string|null $boundary_geojson
 * @property bool $is_active
 * @property CarbonImmutable|null $created_at
 * @property CarbonImmutable|null $updated_at
 * @property-read Municipality $municipality
 */
#[Fillable(['municipality_id', 'name', 'psgc_code', 'centroid_lat', 'centroid_lng', 'boundary_geojson', 'is_active'])]
#[Hidden(['boundary_geojson'])]
class Barangay extends Model
{
    /** @use HasFactory<BarangayFactory> */
    use HasFactory;

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'centroid_lat' => 'decimal:7',
            'centroid_lng' => 'decimal:7',
            'is_active' => 'boolean',
        ];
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
     * @return BelongsTo<Municipality, $this>
     */
    public function municipality(): BelongsTo
    {
        return $this->belongsTo(Municipality::class);
    }

    /**
     * @return HasMany<EnvironmentalConcern, $this>
     */
    public function concerns(): HasMany
    {
        return $this->hasMany(EnvironmentalConcern::class);
    }

    /**
     * Role assignments of the accounts that represent this barangay.
     *
     * @return HasMany<RoleAssignment, $this>
     */
    public function officialAssignments(): HasMany
    {
        return $this->hasMany(RoleAssignment::class)
            ->whereHas('role', fn (Builder $role) => $role->where('slug', RoleSlug::BarangayOfficial));
    }

    /**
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
