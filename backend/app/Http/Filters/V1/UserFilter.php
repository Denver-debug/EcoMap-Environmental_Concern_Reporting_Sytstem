<?php

namespace App\Http\Filters\V1;

use App\Enums\RoleSlug;
use App\Enums\UserStatus;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Validation\Rule;

/**
 * Filters for the account administration list.
 *
 * @extends QueryFilter<User>
 */
class UserFilter extends QueryFilter
{
    protected array $sortable = [
        'name',
        'email',
        'createdAt' => 'created_at',
        'lastLoginAt' => 'last_login_at',
    ];

    protected string $defaultSort = 'name';

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'search' => ['nullable', 'string', 'max:100'],
            'role' => ['nullable', Rule::enum(RoleSlug::class)],
            'status' => ['nullable', Rule::enum(UserStatus::class)],
            'municipality_id' => ['nullable', 'integer'],
            'sort' => ['nullable', 'string', 'max:100', $this->sortRule()],
            'per_page' => ['nullable', 'integer', 'min:1', 'max:100'],
        ];
    }

    /**
     * ?search= matches the name or email address.
     */
    public function search(string $value): void
    {
        $term = '%'.addcslashes($value, '%_\\').'%';

        $this->builder->where(fn (Builder $match) => $match->where('name', 'like', $term)->orWhere('email', 'like', $term));
    }

    /**
     * ?role=menro_staff keeps users holding that role.
     */
    public function role(string $value): void
    {
        $this->builder->whereHas('roleAssignments.role', fn (Builder $role) => $role->where('slug', $value));
    }

    public function status(string $value): void
    {
        $this->builder->where('status', $value);
    }

    /**
     * ?municipality_id= matches residents of the municipality and staff of its office.
     */
    public function municipalityId(string $value): void
    {
        $municipalityId = (int) $value;

        $this->builder->where(fn (Builder $place) => $place
            ->where('municipality_id', $municipalityId)
            ->orWhereHas('roleAssignments.office', fn (Builder $office) => $office->where('municipality_id', $municipalityId)));
    }
}
