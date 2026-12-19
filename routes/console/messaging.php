<?php

use Illuminate\Support\Facades\Schedule;

// Messaging & automation. Cron: * * * * * php artisan schedule:run
Schedule::command('ims:messages:schedule-reminders')->hourly()->withoutOverlapping(30)->onOneServer();
Schedule::command('ims:messages:dispatch')->everyMinute()->withoutOverlapping(10)->onOneServer();
Schedule::command('ims:messages:weekly-summary')->hourly()->withoutOverlapping(10)->onOneServer();
Schedule::command('ims:messages:prune')->dailyAt('03:30')->onOneServer();
