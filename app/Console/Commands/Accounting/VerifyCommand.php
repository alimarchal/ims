<?php

namespace App\Console\Commands\Accounting;

use App\Services\Accounting\AccountingBridge;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

/**
 * Checks balanced entries, branch consistency (no cross-branch postings), missing/stale postings, student ledger vs sub-ledger
 * parity and control accounts vs sub-ledger per branch. Exit code 1 when anything is wrong.
 */
class VerifyCommand extends Command
{
    protected $signature = 'ims:accounting:verify {--company= : IMS company uuid (default: every institute with books)}';

    protected $description = 'Verify the accounting books: balance, branch isolation and student ledger parity';

    public function handle(AccountingBridge $bridge): int
    {
        $query = DB::table('companies')->whereNull('deleted_at')->whereNotNull('accounting_company_id');

        if ($id = $this->option('company')) {
            $query->where('id', $id);
        }

        $failed = false;

        foreach ($query->get(['id', 'name']) as $company) {
            $result = $bridge->verify((string) $company->id);
            $this->line("<info>{$company->name}</info>: ".collect($result['checks'])->map(fn ($n, $k) => "{$n} {$k}")->implode(', '));

            if ($result['problems'] === []) {
                $this->line('  OK: balanced, branch-consistent, nothing missing, student ledgers agree.');

                continue;
            }

            $failed = true;
            $this->table(['Check', 'Problem'], array_map(fn ($p) => [$p['check'], $p['detail']], $result['problems']));
        }

        return $failed ? self::FAILURE : self::SUCCESS;
    }
}
