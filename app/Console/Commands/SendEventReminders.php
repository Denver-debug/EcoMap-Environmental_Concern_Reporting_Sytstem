<?php

namespace App\Console\Commands;

use App\Services\EcoEventService;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;

#[Signature('ecomap:send-event-reminders')]
#[Description('Remind registrants of eco events that start soon')]
class SendEventReminders extends Command
{
    public function handle(EcoEventService $events): int
    {
        $reminded = $events->sendDueReminders();

        $this->components->info(sprintf('%d event(s) reminded.', $reminded));

        return self::SUCCESS;
    }
}
