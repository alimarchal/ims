<?php

namespace App\Console\Commands\Messaging;

use App\Services\Messaging\Dispatcher;
use Illuminate\Console\Command;

class DispatchMessagesCommand extends Command
{
    protected $signature = 'ims:messages:dispatch {--limit= : Maximum rows this run} {--company= : Only this company id}';

    protected $description = 'Send due queued messages (retries with backoff, quiet hours, daily cap)';

    public function handle(Dispatcher $dispatcher): int
    {
        $r = $dispatcher->run($this->option('limit') ? (int) $this->option('limit') : null, $this->option('company') ?: null);
        $this->info("sent {$r['sent']}, failed {$r['failed']}, retry later {$r['retried']}, deferred {$r['deferred']}");

        return self::SUCCESS;
    }
}
