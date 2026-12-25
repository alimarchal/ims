<?php

use App\Support\Schedule\OncePerDay;
use Illuminate\Support\Facades\Schedule;

OncePerDay::command('ims:notifications:prune', '03:20');
Schedule::command('ims:notifications:scan')->hourly()->withoutOverlapping()->onOneServer();
