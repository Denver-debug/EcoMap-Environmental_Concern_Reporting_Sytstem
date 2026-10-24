<?php

namespace App\Console\Commands;

use App\Services\Challenges\ChallengeLifecycleService;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;

#[Signature('ecomap:sync-challenges')]
#[Description('Activate scheduled challenges that are due and complete challenges that have ended')]
class SyncChallengeLifecycle extends Command
{
    public function handle(ChallengeLifecycleService $lifecycle): int
    {
        $changed = $lifecycle->syncDue();

        $this->components->info(sprintf('%d challenge(s) updated.', $changed));

        return self::SUCCESS;
    }
}
