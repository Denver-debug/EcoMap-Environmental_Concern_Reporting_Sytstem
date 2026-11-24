<?php

namespace App\Models;

use App\Services\PetCare;
use App\Support\PetCatalog;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;
use Database\Factories\PetFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * A resident's eco pet. Fullness and happiness are stored as of stats_at
 * and fall a little every hour; read them through currentFullness() and
 * currentHappiness(). Every change goes through {@see PetCare}.
 *
 * @property int $id
 * @property int $user_id
 * @property string $name
 * @property string $species
 * @property string $coat
 * @property int $stage
 * @property int $growth
 * @property int $fullness
 * @property int $happiness
 * @property CarbonImmutable $stats_at
 * @property string|null $hat
 * @property string|null $neck
 * @property list<string>|null $owned_outfits paid outfits bought so far
 * @property int $plays_today
 * @property CarbonImmutable|null $played_on the owner's local date of plays_today
 * @property bool $show_companion
 * @property CarbonImmutable|null $last_fed_at
 * @property CarbonImmutable|null $evolved_at
 * @property CarbonImmutable|null $created_at
 * @property CarbonImmutable|null $updated_at
 * @property-read User $user
 */
#[Fillable(['user_id', 'name', 'species', 'coat', 'fullness', 'happiness', 'stats_at', 'hat', 'neck', 'show_companion'])]
class Pet extends Model
{
    /** @use HasFactory<PetFactory> */
    use HasFactory;

    /**
     * @var array<string, mixed>
     */
    protected $attributes = [
        'stage' => 1,
        'growth' => 0,
        'plays_today' => 0,
        'show_companion' => true,
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'stage' => 'integer',
            'growth' => 'integer',
            'fullness' => 'integer',
            'happiness' => 'integer',
            'stats_at' => 'datetime',
            'owned_outfits' => 'array',
            'plays_today' => 'integer',
            'played_on' => 'date',
            'show_companion' => 'boolean',
            'last_fed_at' => 'datetime',
            'evolved_at' => 'datetime',
        ];
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function currentFullness(?CarbonInterface $at = null): int
    {
        return $this->decayed($this->fullness, PetCatalog::FULLNESS_DECAY_PER_HOUR, $at);
    }

    public function currentHappiness(?CarbonInterface $at = null): int
    {
        return $this->decayed($this->happiness, PetCatalog::HAPPINESS_DECAY_PER_HOUR, $at);
    }

    /**
     * hungry, sad, happy, or okay; hunger shows first.
     */
    public function mood(?CarbonInterface $at = null): string
    {
        $fullness = $this->currentFullness($at);
        $happiness = $this->currentHappiness($at);

        return match (true) {
            $fullness < 25 => 'hungry',
            $happiness < 25 => 'sad',
            $fullness >= 60 && $happiness >= 60 => 'happy',
            default => 'okay',
        };
    }

    /**
     * Play sessions left on $today, the owner's local date (Y-m-d).
     */
    public function playsLeft(string $today): int
    {
        $playedToday = $this->played_on?->toDateString() === $today;

        return $playedToday ? max(0, PetCatalog::PLAYS_PER_DAY - $this->plays_today) : PetCatalog::PLAYS_PER_DAY;
    }

    /**
     * Outfits the pet may wear: free ones the owner's level has reached,
     * and paid ones already bought.
     *
     * @return list<string>
     */
    public function ownedOutfits(int $ownerLevel): array
    {
        $bought = $this->owned_outfits ?? [];

        return array_values(array_filter(
            array_keys(PetCatalog::OUTFITS),
            fn (string $key) => in_array($key, $bought, true)
                || (PetCatalog::OUTFITS[$key]['cost'] === 0 && $ownerLevel >= PetCatalog::OUTFITS[$key]['min_level']),
        ));
    }

    /**
     * Whether the owner's level and the pet's growth open the next stage.
     */
    public function canEvolve(int $ownerLevel): bool
    {
        $next = PetCatalog::stage($this->stage + 1);

        return $next !== null && $ownerLevel >= $next['min_level'] && $this->growth >= $next['min_growth'];
    }

    /**
     * A stat as of $at: the stored value less the hourly decay since stats_at.
     */
    private function decayed(int $value, int $perHour, ?CarbonInterface $at): int
    {
        $seconds = max(0, (int) $this->stats_at->diffInSeconds($at ?? now(), false));

        return max(0, $value - intdiv($seconds * $perHour, 3600));
    }
}
