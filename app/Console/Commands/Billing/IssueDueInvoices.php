<?php

namespace App\Console\Commands\Billing;

use App\Services\Billing\InvoiceService;
use Carbon\CarbonImmutable;
use Illuminate\Console\Command;

class IssueDueInvoices extends Command
{
    protected $signature = 'ims:invoices:issue-due {--date= : Issue invoices scheduled up to this date (default today)}';

    protected $description = 'Issue every scheduled invoice whose issue date has come (numbers them, fires InvoiceIssued). Safe to run many times.';

    public function handle(InvoiceService $invoices): int
    {
        $date = CarbonImmutable::parse($this->option('date') ?: 'today')->toDateString();
        $n = $invoices->issueDue($date);
        $this->info("Issued {$n} invoice(s) up to {$date}.");

        return self::SUCCESS;
    }
}
