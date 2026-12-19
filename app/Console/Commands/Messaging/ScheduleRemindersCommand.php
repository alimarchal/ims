<?php

namespace App\Console\Commands\Messaging;

use App\Services\Messaging\ReminderScheduler;
use Carbon\CarbonImmutable;
use Illuminate\Console\Command;

class ScheduleRemindersCommand extends Command
{
    protected $signature = 'ims:messages:schedule-reminders {--date= : Pretend today is this date (Y-m-d)} {--company= : Only this company id}';

    protected $description = 'Create outbox rows for fee due / overdue / class start / birthday reminder rules (idempotent)';

    public function handle(ReminderScheduler $scheduler): int
    {
        $today = $this->option('date') ? CarbonImmutable::parse((string) $this->option('date')) : null;
        $r = $scheduler->run($today, $this->option('company') ?: null);
        $this->info("Companies: {$r['companies']}, new messages queued: {$r['queued']}");

        return self::SUCCESS;
    }
}
