<?php

use Illuminate\Support\Facades\Schedule;

// Billing / enrolment daily jobs (owner: billing). All idempotent.
Schedule::command('ims:enrollments:progress')->dailyAt('00:20')->withoutOverlapping()->onOneServer();
Schedule::command('ims:invoices:issue-due')->dailyAt('00:30')->withoutOverlapping()->onOneServer();
Schedule::command('ims:invoices:apply-late-fees')->dailyAt('01:10')->withoutOverlapping()->onOneServer();
