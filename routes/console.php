<?php

use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

Schedule::command('stvc:publish-scheduled')->everyMinute()->withoutOverlapping();
Schedule::command('stvc:points-daily')->dailyAt('00:05')->timezone(config('app.timezone'))->withoutOverlapping();
