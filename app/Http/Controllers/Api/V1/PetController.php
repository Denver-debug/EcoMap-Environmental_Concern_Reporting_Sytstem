<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Requests\Api\V1\Pets\AdoptPetRequest;
use App\Http\Requests\Api\V1\Pets\FeedPetRequest;
use App\Http\Requests\Api\V1\Pets\UnlockPetOutfitRequest;
use App\Http\Requests\Api\V1\Pets\UpdatePetRequest;
use App\Http\Resources\V1\PetResource;
use App\Models\Pet;
use App\Models\User;
use App\Services\PetCare;
use App\Services\PointLedger;
use App\Support\PetCatalog;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * @group Eco Pet
 *
 * A virtual pet that grows with the resident: a dog or cat at first, with
 * more creatures to change into as the eco level rises. Food and outfits cost
 * EcoPoints from the balance (never the eco level or a leaderboard rank);
 * life stages, bigger meals, and better outfits open up as the eco level
 * rises. Every response carries the pet, the owner's balance and level,
 * and the catalog, so the app can redraw from any of them.
 */
class PetController extends ApiController
{
    public function __construct(private readonly PetCare $care, private readonly PointLedger $ledger) {}

    /**
     * The user's pet (null before adopting), balance, level, and catalog.
     */
    public function show(Request $request): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();

        return $this->state($request, $user, $user->pet);
    }

    /**
     * Adopt a pet. One per account.
     */
    public function store(AdoptPetRequest $request): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();

        /** @var array{name: string, species: string, coat: string} $attributes */
        $attributes = $request->validated();

        return $this->state($request, $user, $this->care->adopt($user, $attributes), Response::HTTP_CREATED);
    }

    /**
     * Rename, change species, recolour, change outfits, or hide the companion.
     */
    public function update(UpdatePetRequest $request): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();

        /** @var array{name?: string, species?: string, coat?: string, hat?: string|null, neck?: string|null, show_companion?: bool} $attributes */
        $attributes = $request->validated();

        return $this->state($request, $user, $this->care->update($user, $this->petOf($user), $attributes));
    }

    /**
     * Buy a meal with EcoPoints.
     */
    public function feed(FeedPetRequest $request): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();

        return $this->state($request, $user, $this->care->feed($user, $this->petOf($user), $request->string('food')->toString()));
    }

    /**
     * Play with the pet: free, a few times a day.
     */
    public function play(Request $request): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();

        return $this->state($request, $user, $this->care->play($user, $this->petOf($user)));
    }

    /**
     * Grow into the next life stage when the level and growth allow it.
     */
    public function evolve(Request $request): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();

        return $this->state($request, $user, $this->care->evolve($user, $this->petOf($user)));
    }

    /**
     * Unlock an outfit (paid once with EcoPoints, or free at its level) and put it on.
     */
    public function unlockOutfit(UnlockPetOutfitRequest $request): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();

        return $this->state($request, $user, $this->care->unlockOutfit($user, $this->petOf($user), $request->string('outfit')->toString()));
    }

    private function petOf(User $user): Pet
    {
        $pet = $user->pet;
        // Nothing to act on until the user adopts a pet.
        abort_if($pet === null, Response::HTTP_NOT_FOUND);

        return $pet;
    }

    private function state(Request $request, User $user, ?Pet $pet, int $status = Response::HTTP_OK): JsonResponse
    {
        $level = $this->care->ownerLevel($user);

        return response()->json(['data' => [
            'pet' => $pet !== null ? (new PetResource($pet, $level['level'], $this->care->today($user)))->resolve($request) : null,
            'owner' => [
                'balance' => $this->ledger->balance($user),
                'level' => $level,
            ],
            'catalog' => PetCatalog::toArray(),
        ]], $status);
    }
}
