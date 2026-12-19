<?php

use Illuminate\Support\Facades\Schedule;

// Replaces the legacy hard-coded "issued certificate today" mail. Recipients: Certificate settings.
Schedule::command('ims:certificates:daily-digest')->dailyAt('17:30')->timezone('Asia/Karachi')->withoutOverlapping()->onOneServer();
