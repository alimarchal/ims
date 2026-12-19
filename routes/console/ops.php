<?php

use App\Jobs\Ops\QueueHeartbeat;
use Illuminate\Support\Facades\Schedule;

// Operations: heartbeats read by `php artisan ims:doctor`, nightly database backup (pg_dump, keep 14).
Schedule::call(fn () => @file_put_contents(storage_path('app/heartbeat-scheduler'), now()->toIso8601String()))
    ->name('ims:heartbeat:scheduler')->everyMinute()->onOneServer();
Schedule::job(new QueueHeartbeat)->name('ims:heartbeat:queue')->everyFiveMinutes()->onOneServer();
Schedule::command('ims:backup --keep='.(int) config('ims.backup.keep', 14).(config('ims.backup.encrypt') ? ' --encrypt' : ''))
    ->dailyAt((string) config('ims.backup.at', '02:10'))->withoutOverlapping(120)->onOneServer();
