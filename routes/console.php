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
Schedule::command('trackflow:prune')->dailyAt('03:10')->withoutOverlapping(120);
Schedule::command('queue:prune-failed --hours=720')->dailyAt('03:40');
