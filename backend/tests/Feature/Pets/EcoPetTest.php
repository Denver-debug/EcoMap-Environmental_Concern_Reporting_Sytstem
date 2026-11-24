<?php

use App\Enums\PointTransactionType;
use App\Models\EcoPointTransaction;
use App\Models\Pet;
use App\Models\User;
use App\Services\PointLedger;
use App\Services\SystemSettings;

beforeEach(function () {
    ['municipality' => $this->municipality, 'office' => $this->office, 'barangay' => $this->barangay] = createTenant();
    $this->resident = User::factory()->community($this->municipality, $this->barangay)->create();
});

/**
 * Credit EcoPoints the way a verified report does (earned, so it counts towards the eco level).
 */
function earnPetPoints(User $user, int $points): void
{
    app(PointLedger::class)->award($user, $points, PointTransactionType::ReportVerified, 'Verified report', 'test:'.uniqid('', true), $user->municipality_id);
}

describe('adopting', function () {
    it('adopts a pet wearing the starter bandana and returns the owner and catalog', function () {
        earnPetPoints($this->resident, 40);

        $this->actingAs($this->resident)->postJson(route('api.pet.store'), ['name' => 'Bantay', 'species' => 'dog', 'coat' => 'honey'])
            ->assertCreated()
            ->assertJsonPath('data.pet.name', 'Bantay')
            ->assertJsonPath('data.pet.species', 'dog')
            ->assertJsonPath('data.pet.stage.key', 'baby')
            ->assertJsonPath('data.pet.neck', 'green_bandana')
            ->assertJsonPath('data.pet.owned_outfits', ['leaf_sprig', 'green_bandana'])
            ->assertJsonPath('data.pet.fullness', 70)
            ->assertJsonPath('data.pet.plays_left', 5)
            ->assertJsonPath('data.pet.next_stage.key', 'junior')
            ->assertJsonPath('data.pet.can_evolve', false)
            ->assertJsonPath('data.owner.balance', 40)
            ->assertJsonPath('data.owner.level.level', 1)
            ->assertJsonPath('data.catalog.foods.0.key', 'berries');

        expect($this->resident->pet()->sole()->coat)->toBe('honey');
    });

    it('returns no pet before adopting', function () {
        $this->actingAs($this->resident)->getJson(route('api.pet.show'))
            ->assertOk()
            ->assertJsonPath('data.pet', null)
            ->assertJsonPath('data.owner.balance', 0);
    });

    it('rejects a second pet with 422', function () {
        Pet::factory()->ownedBy($this->resident)->create();

        $this->actingAs($this->resident)->postJson(route('api.pet.store'), ['name' => 'Mingming', 'species' => 'cat', 'coat' => 'ash'])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['pet' => 'You already have a pet.']);

        expect(Pet::query()->count())->toBe(1);
    });

    it('requires a name, a species, and a coat from the catalog', function () {
        $this->actingAs($this->resident)->postJson(route('api.pet.store'), [])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['name', 'species', 'coat']);

        $this->actingAs($this->resident)->postJson(route('api.pet.store'), ['name' => '<script>', 'species' => 'dragon', 'coat' => 'gold'])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['name', 'species', 'coat']);

        expect(Pet::query()->count())->toBe(0);
    });

    it('returns 401 to guests', function () {
        $this->getJson(route('api.pet.show'))->assertUnauthorized();
    });

    it('returns 404 for actions before a pet is adopted', function () {
        earnPetPoints($this->resident, 50);

        $this->actingAs($this->resident)->postJson(route('api.pet.feed'), ['food' => 'berries'])
            ->assertNotFound()
            ->assertJsonPath('message', 'Not found.');

        expect(app(PointLedger::class)->balance($this->resident))->toBe(50);
    });
});

describe('feeding', function () {
    it('spends EcoPoints on growth without lowering the eco level or leaderboard rank', function () {
        earnPetPoints($this->resident, 120);
        $pet = Pet::factory()->ownedBy($this->resident)->create(['fullness' => 50, 'happiness' => 50]);

        $this->actingAs($this->resident)->postJson(route('api.pet.feed'), ['food' => 'veggie_bowl'])
            ->assertOk()
            ->assertJsonPath('data.pet.growth', 20)
            ->assertJsonPath('data.pet.fullness', 95)
            ->assertJsonPath('data.pet.happiness', 58)
            ->assertJsonPath('data.owner.balance', 105)
            ->assertJsonPath('data.owner.level.level', 2)
            ->assertJsonPath('data.owner.level.points', 120);

        $spending = EcoPointTransaction::query()->where('type', PointTransactionType::PetFood)->sole();
        expect($spending->points)->toBe(-15)
            ->and($spending->user_id)->toBe($this->resident->id)
            ->and($pet->fresh()->last_fed_at)->not->toBeNull();

        $this->actingAs($this->resident)->getJson(route('api.leaderboard', ['period' => 'all']))
            ->assertOk()
            ->assertJsonPath('data.me.points', 120)
            ->assertJsonPath('data.entries.0.points', 120);
    });

    it('grows a happy pet faster', function () {
        earnPetPoints($this->resident, 20);
        Pet::factory()->ownedBy($this->resident)->create(['fullness' => 10, 'happiness' => 80]);

        // Berries give 6 growth; a happy pet gets 125% (rounded down).
        $this->actingAs($this->resident)->postJson(route('api.pet.feed'), ['food' => 'berries'])
            ->assertOk()
            ->assertJsonPath('data.pet.growth', 7);
    });

    it('rejects food above the owner\'s eco level without charging', function () {
        earnPetPoints($this->resident, 90);
        Pet::factory()->ownedBy($this->resident)->create(['fullness' => 10]);

        $this->actingAs($this->resident)->postJson(route('api.pet.feed'), ['food' => 'eco_feast'])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['food' => 'Reach eco level 4 to unlock the eco feast.']);

        expect(app(PointLedger::class)->balance($this->resident))->toBe(90);
    });

    it('does not count a reward refund towards the eco level that unlocks food', function () {
        earnPetPoints($this->resident, 90);
        EcoPointTransaction::query()->create([
            'user_id' => $this->resident->id,
            'municipality_id' => $this->municipality->id,
            'points' => 40,
            'type' => PointTransactionType::RewardRefunded,
            'reason' => 'Refund · Seedling pack',
            'idempotency_key' => 'test:refund',
            'created_at' => now(),
        ]);
        Pet::factory()->ownedBy($this->resident)->create(['fullness' => 10]);

        // 130 in the balance, but only 90 earned: still level 1.
        $this->actingAs($this->resident)->postJson(route('api.pet.feed'), ['food' => 'veggie_bowl'])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['food' => 'Reach eco level 2 to unlock the garden veggie bowl.']);
    });

    it('rejects food the balance cannot cover', function () {
        earnPetPoints($this->resident, 3);
        $pet = Pet::factory()->ownedBy($this->resident)->create(['fullness' => 10]);

        $this->actingAs($this->resident)->postJson(route('api.pet.feed'), ['food' => 'berries'])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['food' => 'You need 5 EcoPoints for this; you have 3.']);

        expect($pet->fresh()->growth)->toBe(0)
            ->and(EcoPointTransaction::query()->where('type', PointTransactionType::PetFood)->exists())->toBeFalse();
    });

    it('rejects feeding a full pet so points are not wasted', function () {
        earnPetPoints($this->resident, 50);
        Pet::factory()->ownedBy($this->resident)->create(['name' => 'Choco', 'fullness' => 95]);

        $this->actingAs($this->resident)->postJson(route('api.pet.feed'), ['food' => 'berries'])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['food' => 'Choco is full. Try again in a few hours.']);

        expect(app(PointLedger::class)->balance($this->resident))->toBe(50);
    });

    it('rejects an unknown food', function () {
        Pet::factory()->ownedBy($this->resident)->create();

        $this->actingAs($this->resident)->postJson(route('api.pet.feed'), ['food' => 'chocolate'])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['food']);
    });
});

describe('caring over time', function () {
    it('lowers fullness and happiness every hour until the pet is hungry', function () {
        $this->travelTo(now()->startOfHour());
        Pet::factory()->ownedBy($this->resident)->create(['fullness' => 50, 'happiness' => 50, 'stats_at' => now()]);

        $this->travel(5)->hours();
        $this->actingAs($this->resident)->getJson(route('api.pet.show'))
            ->assertJsonPath('data.pet.fullness', 30)
            ->assertJsonPath('data.pet.happiness', 35)
            ->assertJsonPath('data.pet.mood', 'okay');

        $this->travel(5)->hours();
        $this->actingAs($this->resident)->getJson(route('api.pet.show'))
            ->assertJsonPath('data.pet.fullness', 10)
            ->assertJsonPath('data.pet.mood', 'hungry');

        $this->travel(2)->days();
        $this->actingAs($this->resident)->getJson(route('api.pet.show'))
            ->assertJsonPath('data.pet.fullness', 0)
            ->assertJsonPath('data.pet.happiness', 0);
    });

    it('allows five play sessions a day, resetting at midnight in the owner\'s municipality', function () {
        $this->municipality->update(['timezone' => 'Asia/Manila']);
        // 23:00 in Manila.
        $this->travelTo('2026-11-24 15:00:00');
        $pet = Pet::factory()->ownedBy($this->resident)->create(['happiness' => 10, 'stats_at' => now()]);

        foreach (range(1, 5) as $session) {
            $this->actingAs($this->resident)->postJson(route('api.pet.play'))->assertOk()->assertJsonPath('data.pet.plays_left', 5 - $session);
        }

        expect($pet->fresh()->happiness)->toBe(70);

        $this->actingAs($this->resident)->postJson(route('api.pet.play'))
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['pet' => "{$pet->name} is tired from playing. Come back tomorrow!"]);

        // 00:30 the next day in Manila, still the same day in UTC.
        $this->travelTo('2026-11-24 16:30:00');
        $this->actingAs($this->resident)->getJson(route('api.pet.show'))->assertJsonPath('data.pet.plays_left', 5);
        $this->actingAs($this->resident)->postJson(route('api.pet.play'))->assertOk()->assertJsonPath('data.pet.plays_left', 4);
    });
});

describe('outfits', function () {
    it('charges for an outfit once and puts it on', function () {
        earnPetPoints($this->resident, 320);
        $pet = Pet::factory()->ownedBy($this->resident)->create();

        $this->actingAs($this->resident)->postJson(route('api.pet.outfits.store'), ['outfit' => 'straw_hat'])
            ->assertOk()
            ->assertJsonPath('data.pet.hat', 'straw_hat')
            ->assertJsonPath('data.owner.balance', 260);

        $this->actingAs($this->resident)->patchJson(route('api.pet.update'), ['hat' => null])->assertOk()->assertJsonPath('data.pet.hat', null);

        // Wearing it again is free.
        $this->actingAs($this->resident)->postJson(route('api.pet.outfits.store'), ['outfit' => 'straw_hat'])
            ->assertOk()
            ->assertJsonPath('data.pet.hat', 'straw_hat')
            ->assertJsonPath('data.owner.balance', 260);

        expect(EcoPointTransaction::query()->where('type', PointTransactionType::PetOutfit)->count())->toBe(1)
            ->and($pet->fresh()->owned_outfits)->toBe(['straw_hat']);
    });

    it('rejects an outfit above the owner\'s eco level', function () {
        earnPetPoints($this->resident, 150);
        Pet::factory()->ownedBy($this->resident)->create();

        $this->actingAs($this->resident)->postJson(route('api.pet.outfits.store'), ['outfit' => 'hero_cape'])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['outfit' => 'Reach eco level 5 to unlock the hero cape.']);

        expect(app(PointLedger::class)->balance($this->resident))->toBe(150);
    });

    it('rejects wearing an outfit that was not unlocked', function () {
        earnPetPoints($this->resident, 320);
        $pet = Pet::factory()->ownedBy($this->resident)->create(['name' => 'Luna']);

        $this->actingAs($this->resident)->patchJson(route('api.pet.update'), ['hat' => 'straw_hat'])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['hat' => 'Unlock the straw hat before Luna can wear it.']);

        expect($pet->fresh()->hat)->toBeNull();
    });

    it('renames, recolours, and hides the companion', function () {
        $pet = Pet::factory()->ownedBy($this->resident)->create();

        $this->actingAs($this->resident)->patchJson(route('api.pet.update'), ['name' => 'Tisoy', 'coat' => 'midnight', 'show_companion' => false, 'neck' => null])
            ->assertOk()
            ->assertJsonPath('data.pet.name', 'Tisoy')
            ->assertJsonPath('data.pet.coat', 'midnight')
            ->assertJsonPath('data.pet.neck', null)
            ->assertJsonPath('data.pet.show_companion', false);

        expect($pet->fresh()->show_companion)->toBeFalse();
    });
});

describe('species', function () {
    it('lists every species with the eco level that unlocks it', function () {
        $this->actingAs($this->resident)->getJson(route('api.pet.show'))
            ->assertOk()
            ->assertJsonPath('data.catalog.species.0.key', 'dog')
            ->assertJsonPath('data.catalog.species.0.min_level', 1)
            ->assertJsonPath('data.catalog.species.3.key', 'sparkit')
            ->assertJsonPath('data.catalog.species.3.min_level', 3);
    });

    it('refuses to adopt a species above the owner\'s eco level', function () {
        earnPetPoints($this->resident, 120);

        $this->actingAs($this->resident)->postJson(route('api.pet.store'), ['name' => 'Kidlat', 'species' => 'sparkit', 'coat' => 'sunny'])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['species' => 'Reach eco level 3 (Sapling) to unlock the Sparkit.']);

        expect(Pet::query()->count())->toBe(0);
    });

    it('adopts an unlocked species', function () {
        earnPetPoints($this->resident, 120);

        $this->actingAs($this->resident)->postJson(route('api.pet.store'), ['name' => 'Dahon', 'species' => 'leafbun', 'coat' => 'snow'])
            ->assertCreated()
            ->assertJsonPath('data.pet.species', 'leafbun');
    });

    it('changes an unlocked species for free, keeping stage, growth, and outfits', function () {
        earnPetPoints($this->resident, 320);
        $pet = Pet::factory()->ownedBy($this->resident)->atStage(2)->create(['species' => 'dog', 'hat' => 'leaf_sprig']);

        $this->actingAs($this->resident)->patchJson(route('api.pet.update'), ['species' => 'sparkit'])
            ->assertOk()
            ->assertJsonPath('data.pet.species', 'sparkit')
            ->assertJsonPath('data.pet.stage.number', 2)
            ->assertJsonPath('data.pet.growth', $pet->growth)
            ->assertJsonPath('data.pet.hat', 'leaf_sprig')
            ->assertJsonPath('data.owner.balance', 320);
    });

    it('refuses to change into a locked species', function () {
        earnPetPoints($this->resident, 320);
        $pet = Pet::factory()->ownedBy($this->resident)->create(['species' => 'cat']);

        $this->actingAs($this->resident)->patchJson(route('api.pet.update'), ['species' => 'drakelet'])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['species' => 'Reach eco level 6 (Eco Legend) to unlock the Drakelet.']);

        expect($pet->fresh()->species)->toBe('cat');
    });
});

describe('evolving', function () {
    it('evolves once the eco level and growth allow it', function () {
        earnPetPoints($this->resident, 100);
        $pet = Pet::factory()->ownedBy($this->resident)->create(['growth' => 80, 'happiness' => 20]);

        $this->actingAs($this->resident)->getJson(route('api.pet.show'))->assertJsonPath('data.pet.can_evolve', true);

        $this->actingAs($this->resident)->postJson(route('api.pet.evolve'))
            ->assertOk()
            ->assertJsonPath('data.pet.stage.key', 'junior')
            ->assertJsonPath('data.pet.happiness', 100)
            ->assertJsonPath('data.pet.next_stage.key', 'adult')
            ->assertJsonPath('data.pet.can_evolve', false);

        expect($pet->fresh()->evolved_at)->not->toBeNull();
    });

    it('rejects evolving below the required eco level', function () {
        earnPetPoints($this->resident, 99);
        $pet = Pet::factory()->ownedBy($this->resident)->create(['name' => 'Choco', 'growth' => 500]);

        $this->actingAs($this->resident)->postJson(route('api.pet.evolve'))
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['pet' => 'Reach eco level 2 (Sprout) so Choco can become a Junior.']);

        expect($pet->fresh()->stage)->toBe(1);
    });

    it('rejects evolving without enough growth', function () {
        earnPetPoints($this->resident, 300);
        Pet::factory()->ownedBy($this->resident)->create(['name' => 'Choco', 'growth' => 50]);

        $this->actingAs($this->resident)->postJson(route('api.pet.evolve'))
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['pet' => 'Choco needs 30 more growth. Meals help it grow.']);
    });

    it('rejects evolving past the final stage', function () {
        earnPetPoints($this->resident, 5000);
        Pet::factory()->ownedBy($this->resident)->atStage(5)->create(['name' => 'Luna']);

        $this->actingAs($this->resident)->postJson(route('api.pet.evolve'))
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['pet' => 'Luna has reached the final stage.']);
    });
});

it('hides pets from residents when pets or gamification are switched off', function (string $setting) {
    $admin = User::factory()->systemAdmin()->create();
    Pet::factory()->ownedBy($this->resident)->create();
    app(SystemSettings::class)->update([$setting => false], $admin);

    $this->actingAs($this->resident)->getJson(route('api.pet.show'))->assertNotFound()->assertJsonPath('message', 'This feature is turned off.');
    $this->actingAs($this->resident)->postJson(route('api.pet.play'))->assertNotFound();
})->with(['features.pets', 'features.gamification']);
