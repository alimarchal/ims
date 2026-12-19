<?php

namespace App\Jobs\Ops;

use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;

/** Dispatched by the scheduler every 5 minutes; a running queue worker stamps the file that `ims:doctor` reads. */
class QueueHeartbeat implements ShouldQueue
{
    use Dispatchable, Queueable;

    public int $tries = 1;

    public function handle(): void
    {
        @file_put_contents(storage_path('app/heartbeat-queue'), now()->toIso8601String());
    }
}
