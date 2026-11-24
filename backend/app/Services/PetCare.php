<?php

namespace App\Services;

use App\Enums\PointTransactionType;
use App\Models\EcoPointTransaction;
use App\Models\Municipality;
use App\Models\Pet;
use App\Models\User;
use App\Support\EcoLevel;
use App\Support\PetCatalog;
use Closure;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * The only writer of eco pets. Spending runs in a transaction that locks
 * the owner, so two requests can never both spend the same EcoPoints, and
 * the pet, so stats always build on the latest values.
 */
class PetCare
{
    public function __construct(private readonly PointLedger $ledger) {}

    /**
     * The owner's eco level: grows with points earned, never with spending.
     *
     * @return array{level: int, name: string, points: int, min: int, next_name: string|null, next_min: int|null, progress: int}
     */
    public function ownerLevel(User $user): array
    {
        return EcoLevel::for((int) EcoPointTransaction::query()->whereBelongsTo($user)->earned()->sum('points'));
    }

    /**
     * The owner's local date (Y-m-d), when the daily play sessions reset.
     */
    public function today(User $user): string
    {
        $timezone = $user->municipality_id !== null
            ? Municipality::query()->whereKey($user->municipality_id)->value('timezone')
            : null;

        return now()->setTimezone(is_string($timezone) && $timezone !== '' ? $timezone : (string) config('app.timezone'))->toDateString();
    }

    /**
     * @param  array{name: string, species: string, coat: string}  $attributes
     */
    public function adopt(User $user, array $attributes): Pet
    {
        if ($user->pet()->exists()) {
            throw ValidationException::withMessages(['pet' => 'You already have a pet.']);
        }

        $this->ensureSpeciesUnlocked($user, $attributes['species']);

        try {
            return Pet::query()->create([
                'user_id' => $user->id,
                'name' => $attributes['name'],
                'species' => $attributes['species'],
                'coat' => $attributes['coat'],
                'fullness' => 70,
                'happiness' => 70,
                'stats_at' => now(),
                'neck' => 'green_bandana',
            ]);
        } catch (UniqueConstraintViolationException) {
            throw ValidationException::withMessages(['pet' => 'You already have a pet.']);
        }
    }

    /**
     * Rename, change species, recolour, dress, or hide the companion. The
     * species must be unlocked and outfits owned.
     *
     * @param  array{name?: string, species?: string, coat?: string, hat?: string|null, neck?: string|null, show_companion?: bool}  $attributes
     */
    public function update(User $user, Pet $pet, array $attributes): Pet
    {
        if (isset($attributes['species']) && $attributes['species'] !== $pet->species) {
            $this->ensureSpeciesUnlocked($user, $attributes['species']);
        }

        $owned = $pet->ownedOutfits($this->ownerLevel($user)['level']);

        foreach (PetCatalog::SLOTS as $slot) {
            $outfit = $attributes[$slot] ?? null;

            if ($outfit !== null && ! in_array($outfit, $owned, true)) {
                throw ValidationException::withMessages([$slot => sprintf('Unlock the %s before %s can wear it.', Str::lower(PetCatalog::OUTFITS[$outfit]['name']), $pet->name)]);
            }
        }

        $pet->fill($attributes)->save();

        return $pet;
    }

    /**
     * Spend EcoPoints on a meal: fuller, a little happier, and growth
     * towards the next stage (more when the pet is happy).
     */
    public function feed(User $user, Pet $pet, string $food): Pet
    {
        $item = PetCatalog::FOODS[$food];

        return $this->locked($user, $pet, function (User $owner, Pet $pet) use ($food, $item) {
            $now = now();

            if ($this->ownerLevel($owner)['level'] < $item['min_level']) {
                throw ValidationException::withMessages(['food' => sprintf('Reach eco level %d to unlock the %s.', $item['min_level'], Str::lower($item['name']))]);
            }

            $fullness = $pet->currentFullness($now);
            $happiness = $pet->currentHappiness($now);

            if ($fullness >= PetCatalog::FULL_AT) {
                throw ValidationException::withMessages(['food' => sprintf('%s is full. Try again in a few hours.', $pet->name)]);
            }

            $this->spend($owner, $item['cost'], PointTransactionType::PetFood, sprintf('%s for %s', $item['name'], $pet->name), sprintf('pet:%d:food:%s', $pet->id, Str::uuid()->toString()), 'food');

            $pet->forceFill([
                'growth' => $pet->growth + PetCatalog::growthFrom($food, $happiness),
                'fullness' => min(100, $fullness + $item['fullness']),
                'happiness' => min(100, $happiness + $item['happiness']),
                'stats_at' => $now,
                'last_fed_at' => $now,
            ])->save();

            return $pet;
        });
    }

    /**
     * A free play session: happier, a few times a day.
     */
    public function play(User $user, Pet $pet): Pet
    {
        return $this->locked($user, $pet, function (User $owner, Pet $pet) {
            $now = now();
            $today = $this->today($owner);
            $playsLeft = $pet->playsLeft($today);

            if ($playsLeft === 0) {
                throw ValidationException::withMessages(['pet' => sprintf('%s is tired from playing. Come back tomorrow!', $pet->name)]);
            }

            $pet->forceFill([
                'fullness' => $pet->currentFullness($now),
                'happiness' => min(100, $pet->currentHappiness($now) + PetCatalog::PLAY_HAPPINESS),
                'stats_at' => $now,
                'plays_today' => PetCatalog::PLAYS_PER_DAY - $playsLeft + 1,
                'played_on' => $today,
            ])->save();

            return $pet;
        });
    }

    /**
     * Buy an outfit once (free ones only need the level) and put it on.
     */
    public function unlockOutfit(User $user, Pet $pet, string $outfit): Pet
    {
        $item = PetCatalog::OUTFITS[$outfit];

        return $this->locked($user, $pet, function (User $owner, Pet $pet) use ($outfit, $item) {
            if ($this->ownerLevel($owner)['level'] < $item['min_level']) {
                throw ValidationException::withMessages(['outfit' => sprintf('Reach eco level %d to unlock the %s.', $item['min_level'], Str::lower($item['name']))]);
            }

            $bought = $pet->owned_outfits ?? [];

            if ($item['cost'] > 0 && ! in_array($outfit, $bought, true)) {
                // Keyed by outfit, so the same outfit is never paid for twice.
                $this->spend($owner, $item['cost'], PointTransactionType::PetOutfit, sprintf('%s for %s', $item['name'], $pet->name), sprintf('pet:%d:outfit:%s', $pet->id, $outfit), 'outfit');
                $bought[] = $outfit;
            }

            $pet->forceFill(['owned_outfits' => $bought, $item['slot'] => $outfit])->save();

            return $pet;
        });
    }

    /**
     * Grow into the next life stage once the owner's level and the pet's
     * growth allow it. Evolving fills the pet with joy.
     */
    public function evolve(User $user, Pet $pet): Pet
    {
        return $this->locked($user, $pet, function (User $owner, Pet $pet) {
            $next = PetCatalog::stage($pet->stage + 1);

            if ($next === null) {
                throw ValidationException::withMessages(['pet' => sprintf('%s has reached the final stage.', $pet->name)]);
            }

            if ($this->ownerLevel($owner)['level'] < $next['min_level']) {
                throw ValidationException::withMessages(['pet' => sprintf('Reach eco level %d (%s) so %s can become a %s.', $next['min_level'], EcoLevel::LEVELS[$next['min_level'] - 1]['name'], $pet->name, $next['name'])]);
            }

            if ($pet->growth < $next['min_growth']) {
                throw ValidationException::withMessages(['pet' => sprintf('%s needs %d more growth. Meals help it grow.', $pet->name, $next['min_growth'] - $pet->growth)]);
            }

            $now = now();
            $pet->forceFill([
                'stage' => $pet->stage + 1,
                'fullness' => $pet->currentFullness($now),
                'happiness' => 100,
                'stats_at' => $now,
                'evolved_at' => $now,
            ])->save();

            return $pet;
        });
    }

    /**
     * Refuse a species above the owner's eco level.
     */
    private function ensureSpeciesUnlocked(User $user, string $species): void
    {
        $item = PetCatalog::SPECIES[$species];

        if ($this->ownerLevel($user)['level'] < $item['min_level']) {
            throw ValidationException::withMessages(['species' => sprintf('Reach eco level %d (%s) to unlock the %s.', $item['min_level'], EcoLevel::LEVELS[$item['min_level'] - 1]['name'], $item['name'])]);
        }
    }

    /**
     * Run $change with the owner and the pet locked, both freshly read.
     *
     * @param  Closure(User, Pet): Pet  $change
     */
    private function locked(User $user, Pet $pet, Closure $change): Pet
    {
        return DB::transaction(function () use ($user, $pet, $change) {
            $owner = User::query()->lockForUpdate()->findOrFail($user->id);
            $fresh = Pet::query()->lockForUpdate()->findOrFail($pet->id);

            return $change($owner, $fresh);
        });
    }

    /**
     * Debit the cost, refusing when the balance cannot cover it.
     */
    private function spend(User $owner, int $cost, PointTransactionType $type, string $reason, string $key, string $field): void
    {
        $balance = $this->ledger->balance($owner);

        if ($balance < $cost) {
            throw ValidationException::withMessages([$field => sprintf('You need %d EcoPoints for this; you have %d.', $cost, max(0, $balance))]);
        }

        $this->ledger->spend($owner, $cost, $type, $reason, $key);
    }
}
