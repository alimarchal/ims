<?php

namespace App\Services\Payroll;

use App\Models\Payroll\PayrollRun;
use App\Support\Database\Sql;
use Illuminate\Support\Facades\DB;

/**
 * A payslip below zero (a cancelled receipt took back more than the person earned) is not paid and not lost: the next payrolls of the
 * branch take it off (item kind `deduction`, meta.carried). Balance = every net below zero of approved payslips - what was taken off
 * since. In the books it stays on the salary payable account (a debit balance: the person owes it) until then.
 */
final class CarryForward
{
    /** Still to take off per person in a branch (null = every branch). @param ?list<string> $profileIds @return array<string, int> profile id => paisa, only above zero */
    public static function balances(string $companyId, ?string $branchId, ?array $profileIds = null, ?PayrollRun $before = null): array
    {
        $lines = fn () => DB::table('payroll_run_lines as l')->join('payroll_runs as r', 'r.id', '=', 'l.run_id')
            ->where('l.company_id', $companyId)->where('r.status', '<>', 'draft')
            ->when($branchId !== null, fn ($q) => $q->where('r.branch_id', $branchId))
            ->when($profileIds !== null, fn ($q) => $q->whereIn('l.profile_id', $profileIds))
            ->when($before !== null, fn ($q) => $q->where('r.id', '<>', $before->id)->where(fn ($w) => $w->where('r.starts_on', '<', $before->starts_on->toDateString())
                // a payslip approved alone comes before the branch payroll of the same days
                ->when($before->only_profile_id === null, fn ($x) => $x->orWhere(fn ($y) => $y->whereNotNull('r.only_profile_id')->where('r.starts_on', '<=', $before->ends_on->toDateString())))));
        $below = $lines()->where('l.net', '<', 0)->groupBy('l.profile_id')->selectRaw('l.profile_id, -SUM(l.net) AS total')->pluck('total', 'profile_id');
        if ($below->isEmpty()) {
            return [];
        }
        $taken = $lines()->join('payroll_run_items as it', 'it.line_id', '=', 'l.id')->whereIn('l.profile_id', $below->keys())
            ->whereRaw(Sql::json('it.meta', 'carried')." = 'true'")->groupBy('l.profile_id')->selectRaw('l.profile_id, SUM(it.amount) AS total')->pluck('total', 'profile_id');

        return array_filter($below->map(fn ($v, $id) => Paisa::of($v) - Paisa::of($taken[$id] ?? 0))->all(), fn (int $c) => $c > 0);
    }

    /** Payslip item for the part that fits into the pay left. @return ?array<string, mixed> */
    public static function item(int $owed, int $available): ?array
    {
        $take = min($owed, $available);

        return $take <= 0 ? null : ['kind' => 'deduction', 'label' => 'Brought forward from earlier payrolls', 'amount' => $take, 'basis' => Paisa::money($owed),
            'sort' => 19, 'meta' => ['carried' => true, 'left' => Paisa::money($owed - $take)]];
    }
}
