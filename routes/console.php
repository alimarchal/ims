<?php

use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

//Artisan::command('inspire', function () {
//    $this->comment(Inspiring::quote());
//})->purpose('Display an inspiring quote')->hourly();

//Schedule::command('app:update-fee-schedules')->twiceDaily(2, 17)->name('update-fee-schedules');
Schedule::command('app:send-weekly-fee-schedule')->dailyAt('17:30')->timezone('Asia/Karachi')->name('send-weekly-fee-schedule');
Schedule::command('app:update-fee-schedules')->everyFifteenMinutes()->name('update-fee-schedules');
Schedule::command('mail:send-certificate')->dailyAt('16:30')->timezone('Asia/Karachi')->name('send-certificate');
