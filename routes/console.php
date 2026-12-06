<?php

use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

Schedule::command('audit:prune')->daily()->withoutOverlapping();
Schedule::command('security:escalate-alerts')->everyFifteenMinutes()->withoutOverlapping();

Schedule::command('backup:clean')->dailyAt('01:30')->withoutOverlapping()->onOneServer();
Schedule::command('backup:run --only-db')->dailyAt('02:00')->withoutOverlapping()->onOneServer();
Schedule::command('backup:monitor')->dailyAt('03:00')->withoutOverlapping()->onOneServer();
