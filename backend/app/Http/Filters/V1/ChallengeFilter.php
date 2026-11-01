<?php

namespace App\Http\Filters\V1;

use App\Enums\ChallengeScope;
use App\Enums\ChallengeStatus;
use App\Enums\ChallengeType;
use App\Models\Challenge;
use Illuminate\Validation\Rule;

/**
 * Filters for the challenge administration list.
 *
 * @extends QueryFilter<Challenge>
 */
class ChallengeFilter extends QueryFilter
{
    protected array $sortable = [
        'title',
        'startsAt' => 'starts_at',
        'endsAt' => 'ends_at',
        'createdAt' => 'created_at',
        'updatedAt' => 'updated_at',
    ];

    protected string $defaultSort = '-updatedAt';

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'status' => ['nullable', Rule::enum(ChallengeStatus::class)],
            'scope' => ['nullable', Rule::enum(ChallengeScope::class)],
            'type' => ['nullable', Rule::enum(ChallengeType::class)],
            'municipality_id' => ['nullable', 'integer'],
            'search' => ['nullable', 'string', 'max:100'],
            'sort' => ['nullable', 'string', 'max:100', $this->sortRule()],
            'per_page' => ['nullable', 'integer', 'min:1', 'max:100'],
        ];
    }

    public function status(string $value): void
    {
        $this->builder->where('status', $value);
    }

    public function scope(string $value): void
    {
        $this->builder->where('scope', $value);
    }

    public function type(string $value): void
    {
        $this->builder->where('type', $value);
    }

    public function municipalityId(string $value): void
    {
        $this->builder->where('municipality_id', (int) $value);
    }

    /**
     * ?search= matches the challenge title.
     */
    public function search(string $value): void
    {
        $this->builder->where('title', 'like', '%'.addcslashes($value, '%_\\').'%');
    }
}
