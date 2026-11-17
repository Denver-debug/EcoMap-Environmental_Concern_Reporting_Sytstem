<?php

namespace App\Http\Filters\V1;

use App\Enums\EcoEventStatus;
use App\Enums\EcoEventType;
use App\Models\EcoEvent;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Validation\Rule;

/**
 * Filters for the eco event administration list.
 *
 * @extends QueryFilter<EcoEvent>
 */
class EcoEventFilter extends QueryFilter
{
    protected array $sortable = [
        'title',
        'startsAt' => 'starts_at',
        'createdAt' => 'created_at',
        'updatedAt' => 'updated_at',
    ];

    protected string $defaultSort = '-startsAt';

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'status' => ['nullable', Rule::enum(EcoEventStatus::class)],
            'type' => ['nullable', Rule::enum(EcoEventType::class)],
            'when' => ['nullable', Rule::in(['upcoming', 'past'])],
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

    public function type(string $value): void
    {
        $this->builder->where('type', $value);
    }

    /**
     * ?when=upcoming keeps events that have not ended; past keeps the rest.
     */
    public function when(string $value): void
    {
        $this->builder->where('ends_at', $value === 'past' ? '<=' : '>', now());
    }

    public function municipalityId(string $value): void
    {
        $this->builder->where('municipality_id', (int) $value);
    }

    /**
     * ?search= matches the title or the place.
     */
    public function search(string $value): void
    {
        $like = '%'.addcslashes($value, '%_\\').'%';

        $this->builder->where(fn (Builder $query) => $query->where('title', 'like', $like)->orWhere('location_name', 'like', $like));
    }
}
