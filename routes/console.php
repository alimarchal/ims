<?php

use App\Support\Schedule\OncePerDay;

/*
 | Schedule registration point. Modules add their entries in routes/console/<module>.php (auto-loaded below), e.g.
 |   OncePerDay::command('fees:issue-due-invoices', '06:10');   (runs later the same day when the computer was off)
 | Cron on the server: * * * * * php /path/artisan schedule:run
 */

OncePerDay::command('queue:prune-failed --hours=720', '00:10');
OncePerDay::command('activitylog:clean --force', '00:15');

foreach (glob(__DIR__.'/console/*.php') ?: [] as $file) {
    require $file;
}
