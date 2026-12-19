<?php

use Illuminate\Support\Facades\Schedule;

Schedule::command('ims:notifications:prune')->dailyAt('03:20')->withoutOverlapping()->onOneServer();
Schedule::command('ims:notifications:scan')->hourly()->withoutOverlapping()->onOneServer();
