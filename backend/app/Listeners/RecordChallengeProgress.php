<?php

namespace App\Listeners;

use App\Events\ConcernStatusChanged;
use App\Services\Challenges\ChallengeProgressService;

class RecordChallengeProgress
{
    public function __construct(private readonly ChallengeProgressService $progress) {}

    public function handle(ConcernStatusChanged $event): void
    {
        $this->progress->recordConcernEvent($event->concern, $event->to, $event->occurredAt);
    }
}
