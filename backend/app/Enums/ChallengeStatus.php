<?php

namespace App\Enums;

enum ChallengeStatus: string
{
    case Draft = 'draft';
    case Scheduled = 'scheduled';
    case Active = 'active';
    case Paused = 'paused';
    case Completed = 'completed';
    case Archived = 'archived';

    public function label(): string
    {
        return ucfirst($this->value);
    }

    /**
     * @return list<self>
     */
    public function allowedTransitions(): array
    {
        return match ($this) {
            self::Draft => [self::Scheduled, self::Active, self::Archived],
            self::Scheduled => [self::Draft, self::Active],
            self::Active => [self::Paused, self::Completed],
            self::Paused => [self::Active, self::Completed],
            self::Completed => [self::Archived],
            self::Archived => [],
        };
    }

    public function canTransitionTo(self $target): bool
    {
        return in_array($target, $this->allowedTransitions(), true);
    }

    /**
     * Rules, targets, and rewards may only change before a challenge goes live.
     */
    public function rulesEditable(): bool
    {
        return in_array($this, [self::Draft, self::Scheduled], true);
    }

    /**
     * Statuses visible to community participants.
     *
     * @return list<self>
     */
    public static function participantVisible(): array
    {
        return [self::Scheduled, self::Active, self::Paused, self::Completed];
    }
}
