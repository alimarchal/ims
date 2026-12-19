<?php

use Illuminate\Support\Facades\Schedule;

// Teacher portal reminders (in-app notifications with sound; dedupe keys make re-runs harmless).
Schedule::command('ims:teachers:remind')->weekdays()->dailyAt('15:40')->timezone('Asia/Karachi')->withoutOverlapping()->onOneServer();
Schedule::command('ims:teachers:class-soon')->everyFiveMinutes()->timezone('Asia/Karachi')->withoutOverlapping()->onOneServer();
