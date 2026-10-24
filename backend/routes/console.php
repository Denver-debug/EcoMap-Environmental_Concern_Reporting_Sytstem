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
