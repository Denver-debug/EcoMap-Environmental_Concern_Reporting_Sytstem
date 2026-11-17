<?php

use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

// Challenge lifecycle transitions are idempotent, so overlapping or
// repeated runs never issue duplicate rewards.
Schedule::command('ecomap:sync-challenges')->everyMinute()->withoutOverlapping();

// Each event is reminded once per start time, so repeated runs send nothing new.
Schedule::command('ecomap:send-event-reminders')->everyFifteenMinutes()->withoutOverlapping();
