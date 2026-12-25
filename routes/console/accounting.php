<?php

use App\Support\Schedule\OncePerDay;
use Illuminate\Support\Facades\Schedule;

// Accounting: give every new institute/campus its books (cheap no-op when nothing is missing), then prove the books daily.
Schedule::command('ims:accounting:provision --only-missing')->everyTenMinutes()->withoutOverlapping()->onOneServer();
OncePerDay::command('ims:accounting:verify', '03:30');
