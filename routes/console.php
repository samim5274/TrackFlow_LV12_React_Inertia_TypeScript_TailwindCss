<?php

use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

Schedule::command('trackflow:sweep')->everyMinute()->withoutOverlapping(10);
Schedule::command('trackflow:aggregate')->everyTenMinutes()->withoutOverlapping(10);
Schedule::command('trackflow:confirm')->everyFifteenMinutes()->withoutOverlapping(30);
// At night for the people who use the dashboard, whatever the server's clock says.
Schedule::command('trackflow:prune')->timezone(config('tracking.reporting_timezone'))->dailyAt('03:10')->withoutOverlapping(120);
Schedule::command('queue:prune-failed --hours=720')->timezone(config('tracking.reporting_timezone'))->dailyAt('03:40');
Schedule::command('trackflow:alerts')->everyFiveMinutes()->withoutOverlapping(10);
Schedule::command('trackflow:backup')->when(fn () => (bool) config('tracking.backup.key'))
    ->timezone(config('tracking.reporting_timezone'))->dailyAt('02:30')->withoutOverlapping(120)->runInBackground();
