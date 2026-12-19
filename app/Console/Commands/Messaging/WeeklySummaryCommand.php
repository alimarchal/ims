<?php

namespace App\Console\Commands\Messaging;

use App\Services\Messaging\WeeklyFeeSummary;
use Illuminate\Console\Command;

class WeeklySummaryCommand extends Command
{
    protected $signature = 'ims:messages:weekly-summary {--force : Ignore the configured weekday/hour} {--company= : Only this company id}';

    protected $description = 'Queue the weekly fee-schedule summary e-mail (unpaid lines of students starting within 7 days) for companies that enabled it';

    public function handle(WeeklyFeeSummary $summary): int
    {
        $n = $summary->run(null, (bool) $this->option('force'), $this->option('company') ?: null);
        $this->info("summary e-mails queued: {$n}");

        return self::SUCCESS;
    }
}
