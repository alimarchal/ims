<?php

use Illuminate\Support\Facades\Schedule;

// CRM: appointment reminders and scheduled campaigns. Cron: * * * * * php artisan schedule:run
Schedule::command('ims:crm:appointment-reminders')->everyFiveMinutes()->withoutOverlapping(10)->onOneServer();
Schedule::command('ims:crm:run-campaigns')->everyMinute()->withoutOverlapping(10)->onOneServer();
