<?php

namespace App\Console\Commands\Accounting;

use App\Services\Accounting\AccountingBridge;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

/**
 * Create/repair the accounting books of every institute (or one): accounting company + branch per IMS company/branch,
 * chart extras, control accounts, roles, monthly periods, branch voucher series. Idempotent; also scheduled every 10 minutes
 * (routes/console/accounting.php) so a new institute or campus gets its books without anyone running anything.
 */
class ProvisionCommand extends Command
{
    protected $signature = 'ims:accounting:provision {--company= : IMS company uuid (default: every institute)} {--only-missing : Only institutes/branches without books}';

    protected $description = 'Provision or repair the accounting books (company, branches, chart, periods) of every institute';

    public function handle(AccountingBridge $bridge): int
    {
        $query = DB::table('companies')->whereNull('deleted_at')->orderBy('created_at');

        if ($id = $this->option('company')) {
            $query->where('id', $id);
        }

        if ($this->option('only-missing')) {
            $query->where(fn ($q) => $q->whereNull('accounting_company_id')
                ->orWhereExists(fn ($b) => $b->from('branches')->whereColumn('branches.company_id', 'companies.id')->whereNull('branches.accounting_branch_id')->whereNull('branches.deleted_at')));
        }

        $rows = [];

        foreach ($query->get(['id', 'name']) as $company) {
            $report = $bridge->provision((string) $company->id);
            $rows[] = [$company->name, $report['company'], $report['branches'], $report['periods']];
        }

        if ($rows !== [] || ! $this->option('only-missing')) {
            $this->table(['Institute', 'Books', 'Branches', 'Periods'], $rows);
        }

        return self::SUCCESS;
    }
}
