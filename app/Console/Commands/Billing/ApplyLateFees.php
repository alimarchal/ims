<?php

namespace App\Console\Commands\Billing;

use App\Services\Billing\LateFeeService;
use Carbon\CarbonImmutable;
use Illuminate\Console\Command;

class ApplyLateFees extends Command
{
    protected $signature = 'ims:invoices:apply-late-fees {--date= : Run as of this date (default today)}';

    protected $description = 'Add one late fine line to every overdue issued invoice past its grace days (idempotent: an invoice is fined once).';

    public function handle(LateFeeService $fees): int
    {
        $date = CarbonImmutable::parse($this->option('date') ?: 'today')->toDateString();
        $n = $fees->applyAll($date);
        $this->info("Added {$n} late fine(s) as of {$date}.");

        return self::SUCCESS;
    }
}
