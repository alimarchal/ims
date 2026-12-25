<?php

use App\Support\Schedule\OncePerDay;
use Illuminate\Support\Facades\Schedule;

// Messaging & automation. Cron: * * * * * php artisan schedule:run
Schedule::command('ims:messages:schedule-reminders')->hourly()->withoutOverlapping(30)->onOneServer();
Schedule::command('ims:messages:dispatch')->everyMinute()->withoutOverlapping(10)->onOneServer();
Schedule::command('ims:messages:weekly-summary')->hourly()->withoutOverlapping(10)->onOneServer();
OncePerDay::command('ims:messages:prune', '03:30');
