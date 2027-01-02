<?php

use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

Schedule::command('pixelstats:sync')->everyFifteenMinutes()->withoutOverlapping();
Schedule::command('pixelstats:sync-football')->everyFifteenMinutes()->withoutOverlapping();
Schedule::command('pixelstats:settle-personal-bets')->everyFifteenMinutes()->withoutOverlapping();
Schedule::command('pixelstats:odds-history')->everyFifteenMinutes()->withoutOverlapping();
Schedule::command('pixelstats:post-match-review --recent')->hourly()->withoutOverlapping();

$nflSeason = now('UTC')->month <= 7 ? now('UTC')->year - 1 : now('UTC')->year;
Schedule::command('pixelstats:nfl-model-history', [$nflSeason])->dailyAt('11:00')->timezone('UTC')->withoutOverlapping(30)
    ->when(fn (): bool => now('UTC')->month >= 8 || now('UTC')->month <= 2);
