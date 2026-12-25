<?php

use App\Jobs\Ops\QueueHeartbeat;
use App\Support\Schedule\OncePerDay;
use Illuminate\Support\Facades\Schedule;

// Operations: heartbeats read by `php artisan ims:doctor`, daily database backup (keep 14).
Schedule::call(fn () => @file_put_contents(storage_path('app/heartbeat-scheduler'), now()->toIso8601String()))
    ->name('ims:heartbeat:scheduler')->everyMinute()->onOneServer();
Schedule::job(new QueueHeartbeat)->name('ims:heartbeat:queue')->everyFiveMinutes()->onOneServer();
OncePerDay::command('ims:backup --keep='.(int) config('ims.backup.keep', 14).(config('ims.backup.encrypt') ? ' --encrypt' : ''), (string) config('ims.backup.at', '02:10'));
