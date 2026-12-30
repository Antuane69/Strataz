<?php

use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

Schedule::command('strataz:sync')->everyFifteenMinutes()->withoutOverlapping();
Schedule::command('strataz:sync-football')->everyFifteenMinutes()->withoutOverlapping();
