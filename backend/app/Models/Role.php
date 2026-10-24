<?php

namespace App\Models;

use App\Enums\RoleSlug;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

/**
 * Lookup table for the fixed set of platform roles. Rows are seeded from
 * {@see RoleSlug}; permissions are defined in policies, not in the database.
 *
 * @property int $id
 * @property RoleSlug $slug
 * @property string $name
 * @property string $scope
 * @property string|null $description
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 */
#[Fillable(['slug', 'name', 'scope', 'description'])]
class Role extends Model
{
    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'slug' => RoleSlug::class,
        ];
    }

    /**
     * @return HasMany<RoleAssignment, $this>
     */
    public function assignments(): HasMany
    {
        return $this->hasMany(RoleAssignment::class);
    }

    public static function for(RoleSlug $slug): self
    {
        return static::query()->firstOrCreate(
            ['slug' => $slug],
            ['name' => $slug->label(), 'scope' => $slug->scope(), 'description' => $slug->description()],
        );
    }
}
