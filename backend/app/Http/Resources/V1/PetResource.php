<?php

namespace App\Http\Resources\V1;

use App\Models\Pet;
use App\Support\PetCatalog;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * A pet with its stats as of now. Needs the owner's eco level (for owned
 * outfits and evolving) and local date (for today's play sessions).
 *
 * @mixin Pet
 */
class PetResource extends JsonResource
{
    public function __construct(Pet $resource, private readonly int $ownerLevel, private readonly string $today)
    {
        parent::__construct($resource);
    }

    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        $now = now();
        $stage = PetCatalog::stage($this->stage);
        $next = PetCatalog::stage($this->stage + 1);

        return [
            'id' => $this->id,
            'name' => $this->name,
            'species' => $this->species,
            'coat' => $this->coat,
            'stage' => [
                'number' => $this->stage,
                'key' => $stage['key'] ?? null,
                'name' => $stage['name'] ?? null,
            ],
            // null at the final stage.
            'next_stage' => $next !== null ? ['number' => $this->stage + 1, ...$next] : null,
            'can_evolve' => $this->resource->canEvolve($this->ownerLevel),
            'growth' => $this->growth,
            'fullness' => $this->resource->currentFullness($now),
            'happiness' => $this->resource->currentHappiness($now),
            // hungry, sad, happy, or okay
            'mood' => $this->resource->mood($now),
            'hat' => $this->hat,
            'neck' => $this->neck,
            'owned_outfits' => $this->resource->ownedOutfits($this->ownerLevel),
            'plays_left' => $this->resource->playsLeft($this->today),
            'show_companion' => $this->show_companion,
            'last_fed_at' => $this->last_fed_at?->toIso8601String(),
            'evolved_at' => $this->evolved_at?->toIso8601String(),
            'adopted_at' => $this->created_at?->toIso8601String(),
        ];
    }
}
