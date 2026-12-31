<?php

use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

if (config('database.default') === 'sqlite') {
    Schedule::command('dsr:backup')->dailyAt('02:00')->withoutOverlapping();
}
Schedule::command('reports:process-inbox')->everyMinute()->withoutOverlapping();
Schedule::command('reports:build-workbook')->everyMinute()->withoutOverlapping();
Schedule::command('reports:email-workbook')->dailyAt('22:30')->timezone(config('dsr.timezone'))->withoutOverlapping(10);
Schedule::command('reports:remind-missing')->dailyAt('22:00')->timezone(config('dsr.timezone'))->withoutOverlapping();
