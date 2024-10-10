<?php

use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote')->hourly();

//Schedule::command('app:update-fee-schedules')->twiceDaily(2, 17)->name('update-fee-schedules');
Schedule::command('app:update-fee-schedules')->everyFiveMinutes()->name('update-fee-schedules');
