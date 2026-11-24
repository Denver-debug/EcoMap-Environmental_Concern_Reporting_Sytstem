<?php

namespace App\Support;

/**
 * Everything a resident's eco pet can be, eat, and wear. Life stages and
 * the better foods and outfits open up as the owner's eco level rises
 * (see {@see EcoLevel}); food and outfits cost EcoPoints from the balance,
 * which never lowers the owner's level.
 */
final class PetCatalog
{
    /**
     * What the pet can be. Dogs and cats are open to everyone; the other
     * creatures unlock as the owner's eco level rises, and an unlocked pet
     * can change into any of them for free, keeping its stage, growth, and
     * outfits. `coat` is the coat suggested when choosing one.
     *
     * @var array<string, array{name: string, description: string, min_level: int, coat: string}>
     */
    public const SPECIES = [
        'dog' => ['name' => 'Dog', 'description' => 'A loyal, fluffy pup.', 'min_level' => 1, 'coat' => 'ash'],
        'cat' => ['name' => 'Cat', 'description' => 'A curious, cuddly kitten.', 'min_level' => 1, 'coat' => 'ginger'],
        'leafbun' => ['name' => 'Leafbun', 'description' => 'A garden bunny with leafy ears and a sprout on its head.', 'min_level' => 2, 'coat' => 'snow'],
        'sparkit' => ['name' => 'Sparkit', 'description' => 'An electric squirrel that crackles with clean solar energy.', 'min_level' => 3, 'coat' => 'sunny'],
        'emberfox' => ['name' => 'Emberfox', 'description' => 'A fox kit whose tail glows like a campfire.', 'min_level' => 4, 'coat' => 'ginger'],
        'tidalot' => ['name' => 'Tidalot', 'description' => 'A river otter that keeps the waterways clean.', 'min_level' => 5, 'coat' => 'ocean'],
        'drakelet' => ['name' => 'Drakelet', 'description' => 'A baby forest dragon, guardian of the old trees.', 'min_level' => 6, 'coat' => 'jade'],
    ];

    /**
     * Fur colours. Free to choose and to change.
     *
     * @var array<string, array{name: string, color: string}>
     */
    public const COATS = [
        'honey' => ['name' => 'Honey', 'color' => '#e0a458'],
        'cocoa' => ['name' => 'Cocoa', 'color' => '#8b5a3c'],
        'snow' => ['name' => 'Snow', 'color' => '#f2ede4'],
        'ash' => ['name' => 'Ash', 'color' => '#8d949c'],
        'ginger' => ['name' => 'Ginger', 'color' => '#e8833a'],
        'midnight' => ['name' => 'Midnight', 'color' => '#3d4150'],
        'sunny' => ['name' => 'Sunny', 'color' => '#f5c542'],
        'jade' => ['name' => 'Jade', 'color' => '#4fae7a'],
        'ocean' => ['name' => 'Ocean', 'color' => '#4a90c8'],
        'violet' => ['name' => 'Violet', 'color' => '#8c6bc8'],
    ];

    /**
     * Life stages in order. Evolving to a stage needs the owner's eco level
     * and the growth the pet gains from food.
     *
     * @var list<array{key: string, name: string, min_level: int, min_growth: int}>
     */
    public const STAGES = [
        ['key' => 'baby', 'name' => 'Baby', 'min_level' => 1, 'min_growth' => 0],
        ['key' => 'junior', 'name' => 'Junior', 'min_level' => 2, 'min_growth' => 80],
        ['key' => 'adult', 'name' => 'Adult', 'min_level' => 3, 'min_growth' => 250],
        ['key' => 'guardian', 'name' => 'Guardian', 'min_level' => 5, 'min_growth' => 600],
        ['key' => 'legend', 'name' => 'Legend', 'min_level' => 6, 'min_growth' => 1200],
    ];

    /**
     * Food bought with EcoPoints. Bigger meals unlock at higher levels and
     * give more growth per point.
     *
     * @var array<string, array{name: string, description: string, cost: int, min_level: int, growth: int, fullness: int, happiness: int}>
     */
    public const FOODS = [
        'berries' => [
            'name' => 'Wild berries',
            'description' => 'A light snack picked from the hedgerow.',
            'cost' => 5,
            'min_level' => 1,
            'growth' => 6,
            'fullness' => 20,
            'happiness' => 4,
        ],
        'veggie_bowl' => [
            'name' => 'Garden veggie bowl',
            'description' => 'Fresh greens from a community garden.',
            'cost' => 15,
            'min_level' => 2,
            'growth' => 20,
            'fullness' => 45,
            'happiness' => 8,
        ],
        'eco_feast' => [
            'name' => 'Eco feast',
            'description' => 'A zero-waste banquet for a true eco hero.',
            'cost' => 40,
            'min_level' => 4,
            'growth' => 60,
            'fullness' => 80,
            'happiness' => 15,
        ],
    ];

    /**
     * Wearables, one per slot. A free outfit is owned as soon as its level
     * is reached; the others are bought once.
     *
     * @var array<string, array{name: string, slot: string, cost: int, min_level: int}>
     */
    public const OUTFITS = [
        'leaf_sprig' => ['name' => 'Leaf sprig', 'slot' => 'hat', 'cost' => 0, 'min_level' => 1],
        'flower_crown' => ['name' => 'Flower crown', 'slot' => 'hat', 'cost' => 25, 'min_level' => 2],
        'straw_hat' => ['name' => 'Straw hat', 'slot' => 'hat', 'cost' => 60, 'min_level' => 3],
        'ranger_cap' => ['name' => 'Ranger cap', 'slot' => 'hat', 'cost' => 100, 'min_level' => 4],
        'guardian_crown' => ['name' => 'Guardian crown', 'slot' => 'hat', 'cost' => 180, 'min_level' => 5],
        'legend_halo' => ['name' => 'Legend halo', 'slot' => 'hat', 'cost' => 300, 'min_level' => 6],
        'green_bandana' => ['name' => 'Green bandana', 'slot' => 'neck', 'cost' => 0, 'min_level' => 1],
        'bell_collar' => ['name' => 'Bell collar', 'slot' => 'neck', 'cost' => 20, 'min_level' => 2],
        'knit_scarf' => ['name' => 'Recycled knit scarf', 'slot' => 'neck', 'cost' => 50, 'min_level' => 3],
        'bow_tie' => ['name' => 'Bamboo bow tie', 'slot' => 'neck', 'cost' => 80, 'min_level' => 4],
        'hero_cape' => ['name' => 'Hero cape', 'slot' => 'neck', 'cost' => 150, 'min_level' => 5],
    ];

    /**
     * @var list<string>
     */
    public const SLOTS = ['hat', 'neck'];

    /**
     * Fullness and happiness lost per hour while nobody cares for the pet.
     */
    public const FULLNESS_DECAY_PER_HOUR = 4;

    public const HAPPINESS_DECAY_PER_HOUR = 3;

    /**
     * Play sessions per day, and the happiness each one gives.
     */
    public const PLAYS_PER_DAY = 5;

    public const PLAY_HAPPINESS = 12;

    /**
     * Food is refused at or above this fullness, so points are not wasted.
     */
    public const FULL_AT = 95;

    /**
     * A happy pet (happiness at or above this) grows faster from food.
     */
    public const HAPPY_AT = 70;

    public const HAPPY_GROWTH_PERCENT = 125;

    /**
     * @return array{key: string, name: string, min_level: int, min_growth: int}|null
     */
    public static function stage(int $number): ?array
    {
        return self::STAGES[$number - 1] ?? null;
    }

    public static function lastStage(): int
    {
        return count(self::STAGES);
    }

    /**
     * Growth one meal gives, with the happy bonus when it applies.
     */
    public static function growthFrom(string $food, int $happiness): int
    {
        $growth = self::FOODS[$food]['growth'];

        return $happiness >= self::HAPPY_AT ? intdiv($growth * self::HAPPY_GROWTH_PERCENT, 100) : $growth;
    }

    /**
     * Everything above, as sent to the app.
     *
     * @return array<string, mixed>
     */
    public static function toArray(): array
    {
        $keyed = fn (array $items) => array_map(
            fn (string $key, array $item) => ['key' => $key, ...$item],
            array_keys($items),
            array_values($items),
        );

        return [
            'species' => $keyed(self::SPECIES),
            'coats' => $keyed(self::COATS),
            'stages' => array_map(
                fn (array $stage, int $index) => ['number' => $index + 1, ...$stage],
                self::STAGES,
                array_keys(self::STAGES),
            ),
            'foods' => $keyed(self::FOODS),
            'outfits' => $keyed(self::OUTFITS),
            'rules' => [
                'plays_per_day' => self::PLAYS_PER_DAY,
                'play_happiness' => self::PLAY_HAPPINESS,
                'full_at' => self::FULL_AT,
                'happy_at' => self::HAPPY_AT,
                'happy_growth_percent' => self::HAPPY_GROWTH_PERCENT,
                'fullness_decay_per_hour' => self::FULLNESS_DECAY_PER_HOUR,
                'happiness_decay_per_hour' => self::HAPPINESS_DECAY_PER_HOUR,
            ],
        ];
    }
}
