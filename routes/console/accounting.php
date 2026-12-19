<?php

use Illuminate\Support\Facades\Schedule;

// Accounting: give every new institute/campus its books (cheap no-op when nothing is missing), then prove the books daily.
Schedule::command('ims:accounting:provision --only-missing')->everyTenMinutes()->withoutOverlapping()->onOneServer();
Schedule::command('ims:accounting:verify')->dailyAt('03:30')->withoutOverlapping()->onOneServer();
