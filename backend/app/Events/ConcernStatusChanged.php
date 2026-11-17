<?php

namespace App\Events;

use App\Enums\ConcernStatus;
use App\Models\EnvironmentalConcern;
use App\Models\User;
use Carbon\CarbonInterface;
use Illuminate\Foundation\Events\Dispatchable;

/**
 * Dispatched inside the workflow transaction whenever a report changes
 * status (including its initial submission). Listeners run synchronously so
 * points, challenge progress, and notifications commit or roll back with
 * the status change.
 */
class ConcernStatusChanged
{
    use Dispatchable;

    public function __construct(
        public readonly EnvironmentalConcern $concern,
        public readonly ?ConcernStatus $from,
        public readonly ConcernStatus $to,
        public readonly ?User $actor,
        public readonly ?string $note,
        public readonly CarbonInterface $occurredAt,
    ) {}
}
