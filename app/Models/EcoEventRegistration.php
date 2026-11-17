<?php

namespace App\Models;

use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Str;

/**
 * A resident's place at an eco event. The ticket code is what MENRO staff
 * scan to check the resident in.
 *
 * @property int $id
 * @property int $eco_event_id
 * @property int $user_id
 * @property int|null $barangay_id
 * @property string $ticket_code
 * @property CarbonImmutable $registered_at
 * @property CarbonImmutable|null $checked_in_at
 * @property int|null $checked_in_by_id
 * @property string|null $check_in_method ticket or roster
 * @property CarbonImmutable|null $created_at
 * @property CarbonImmutable|null $updated_at
 * @property-read EcoEvent $event
 * @property-read User $user
 * @property-read Barangay|null $barangay
 * @property-read User|null $checkedInBy
 */
#[Fillable(['eco_event_id', 'user_id', 'barangay_id', 'ticket_code', 'registered_at'])]
class EcoEventRegistration extends Model
{
    /**
     * No 0/O or 1/I, so a code read aloud or typed from a screen is unambiguous.
     */
    private const TICKET_ALPHABET = 'ABCDEFGHJKLMNPQRSTUVWXYZ23456789';

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'registered_at' => 'datetime',
            'checked_in_at' => 'datetime',
        ];
    }

    /**
     * @return BelongsTo<EcoEvent, $this>
     */
    public function event(): BelongsTo
    {
        return $this->belongsTo(EcoEvent::class, 'eco_event_id');
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /**
     * @return BelongsTo<Barangay, $this>
     */
    public function barangay(): BelongsTo
    {
        return $this->belongsTo(Barangay::class);
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function checkedInBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'checked_in_by_id');
    }

    public static function newTicketCode(): string
    {
        $alphabet = self::TICKET_ALPHABET;

        do {
            $code = '';

            for ($i = 0; $i < 8; $i++) {
                $code .= $alphabet[random_int(0, strlen($alphabet) - 1)];
            }
        } while (self::query()->where('ticket_code', $code)->exists());

        return $code;
    }

    /**
     * The code inside whatever was scanned or typed: "ecomap:ticket:K7QM-4D2P",
     * "k7qm 4d2p", and "K7QM4D2P" all give K7QM4D2P.
     */
    public static function normalizeTicketCode(string $input): string
    {
        $code = Str::afterLast(trim($input), ':');

        return Str::upper((string) preg_replace('/[^A-Za-z0-9]/', '', $code));
    }
}
