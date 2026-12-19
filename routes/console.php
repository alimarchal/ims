<?php

use Illuminate\Support\Facades\Schedule;

/*
 | Schedule registration point. Modules add their entries in routes/console/<module>.php (auto-loaded below), e.g.
 |   Schedule::command('fees:issue-due-invoices')->dailyAt('06:10')->withoutOverlapping()->onOneServer();
 | Cron on the server: * * * * * php /path/artisan schedule:run
 */

Schedule::command('queue:prune-failed --hours=720')->daily();
Schedule::command('activitylog:clean --force')->weekly();

foreach (glob(__DIR__.'/console/*.php') ?: [] as $file) {
    require $file;
}
