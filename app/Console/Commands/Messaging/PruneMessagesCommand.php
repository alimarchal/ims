<?php

namespace App\Console\Commands\Messaging;

use App\Support\Tenancy\CurrentTenant;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

class PruneMessagesCommand extends Command
{
    protected $signature = 'ims:messages:prune';

    protected $description = 'Delete old finished outbox rows and webhook idempotency keys (retention in config/messaging.php)';

    public function handle(CurrentTenant $tenant): int
    {
        $days = (int) config('messaging.dispatch.retention_days', 400);
        $n = $tenant->withoutTenancy(function () use ($days) {
            DB::table('messaging_webhook_events')->where('received_at', '<', now()->subDays(14))->delete();

            return DB::table('message_outbox')->where('status', '!=', 'queued')->where('created_at', '<', now()->subDays($days))->delete();
        });
        $this->info("pruned {$n} messages");

        return self::SUCCESS;
    }
}
