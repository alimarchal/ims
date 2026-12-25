<?php

namespace App\Services\Accounting\Concerns;

use Alimarchal\LaravelChartOfAccounts\Exceptions\AccountingException;
use Alimarchal\LaravelChartOfAccounts\Models\AccountRole;
use Alimarchal\LaravelChartOfAccounts\Models\AccountType;
use Alimarchal\LaravelChartOfAccounts\Models\Branch as LedgerBranch;
use Alimarchal\LaravelChartOfAccounts\Models\ChartOfAccount;
use Alimarchal\LaravelChartOfAccounts\Models\JournalEntry;
use Alimarchal\LaravelChartOfAccounts\Services\ChartOfAccountService;
use Alimarchal\LaravelChartOfAccounts\Services\JournalEntryService;
use Alimarchal\LaravelChartOfAccounts\Services\PayrollService;
use Alimarchal\LaravelChartOfAccounts\Support\AccountRoles;
use Alimarchal\LaravelChartOfAccounts\Support\Money;
use App\Exceptions\RuleViolation;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;

/**
 * Payroll postings (module `payroll`, App\Services\Payroll\*). The IMS payroll engine computes every payslip (fee share, base,
 * deductions, security retention, advances) because the package's PayrollRun is one run per company and month with no fee-share
 * or retention concept; the BOOKING follows the package's payroll conventions: origin_module `payroll` (the only origin allowed
 * on the payroll control account), the package payroll account roles `salary_expense`, `net_salary_payable` and `employee_advances`,
 * and the branch's own voucher series. Every entry is idempotent on its key (`payroll:<...>`).
 *
 * Accounts by payroll role (defaults; the package / IMS account roles win when an accountant re-points them):
 *   salary 5101 (package role salary_expense), share 5120 (IMS role ims.expense.teacher_share), payable 2103 (net_salary_payable,
 *   control: payroll), advances 1105 (employee_advances), security 2109 Staff Security Deposits Payable (created on first use),
 *   fines 4202 (ims.income.fine), money = cash 1101 / bank 1108 by method.
 */
trait PostsPayroll
{
    /** Payroll role => [package role or null, IMS role or null, default code]. */
    private const PAYROLL_ACCOUNTS = [
        'salary' => ['salary_expense', null, '5101'],
        'share' => [null, 'ims.expense.teacher_share', '5120'],
        'payable' => ['net_salary_payable', null, '2103'],
        'advances' => ['employee_advances', null, '1105'],
        'security' => [null, 'ims.payroll.security', '2109'],
        'fines' => [null, 'ims.income.fine', '4202'],
    ];

    /**
     * Post one balanced payroll entry in an IMS branch. $lines: role (salary|share|payable|advances|security|fines|money) and SIGNED
     * paisa (positive = debit, negative = credit); lines of one role are netted; zero lines are dropped.
     * $voucher: 'JV' (salary run) or 'PV' (money out: CPV for cash, BPV for bank by $method).
     *
     * @param  list<array{role: string, cents: int, description?: ?string}>  $lines
     * @return array{id: int, number: string}
     */
    public function payrollEntry(string $imsCompanyId, string $imsBranchId, string $key, string $voucher, ?string $method, string $date, string $description, array $lines, ?string $reference = null): array
    {
        return $this->inBranch($imsCompanyId, $imsBranchId, fn (LedgerBranch $ledger) => $this->guard(function () use ($ledger, $key, $voucher, $method, $date, $description, $lines, $reference): array {
            $key = 'payroll:'.$key;
            $existing = JournalEntry::query()->where('idempotency_key', $key)->first();

            if ($existing !== null) {
                if ((int) $existing->branch_id !== (int) $ledger->id) {
                    throw new RuleViolation('payroll_duplicate', __('This payroll posting already exists in another branch.'));
                }

                return ['id' => (int) $existing->id, 'number' => (string) $existing->voucher_number];
            }

            $byAccount = [];
            $labels = [];

            foreach ($lines as $line) {
                if ($line['cents'] === 0) {
                    continue;
                }

                $account = $line['role'] === 'money' ? $this->roleAccount($method === 'bank' ? 'bank' : 'cash') : $this->payrollAccount($line['role']);
                $byAccount[$account->id] = ($byAccount[$account->id] ?? 0) + $line['cents'];
                $labels[$account->id] ??= $line['description'] ?? null;
            }

            $entryLines = [];

            foreach ($byAccount as $accountId => $cents) {
                if ($cents === 0) {
                    continue;
                }

                $entryLines[] = ['chart_of_account_id' => $accountId, 'debit' => $cents > 0 ? Money::fromCents($cents) : 0, 'credit' => $cents < 0 ? Money::fromCents(-$cents) : 0, 'description' => $labels[$accountId] ?? $description];
            }

            if (array_sum($byAccount) !== 0 || count($entryLines) < 2) {
                throw new RuleViolation('payroll_unbalanced', __('The payroll posting does not balance; nothing was booked.'));
            }

            $type = $voucher === 'PV' ? ($method === 'bank' ? 'BPV' : 'CPV') : 'JV';
            $this->ensurePeriodFor($date);

            try {
                $entry = DB::transaction(fn (): JournalEntry => app(JournalEntryService::class)->create([
                    'branch_id' => $ledger->id,
                    'voucher_type_id' => $this->voucherTypeId($type, $ledger),
                    'origin_module' => PayrollService::ORIGIN,
                    'entry_date' => $date,
                    'reference' => $reference !== null ? mb_substr($reference, 0, 100) : null,
                    'description' => mb_substr($description, 0, 1000),
                    'idempotency_key' => $key,
                    'lines' => $entryLines,
                    'auto_post' => true,
                    'system_generated' => true,
                ]), 3);
            } catch (UniqueConstraintViolationException) {
                $entry = JournalEntry::query()->where('idempotency_key', $key)->firstOrFail();
            }

            return ['id' => (int) $entry->id, 'number' => (string) $entry->voucher_number];
        }));
    }

    /** Reverse a payroll entry of the branch (unpost a run, void an advance). Returns the reversal's voucher number. */
    public function reversePayrollEntry(string $imsCompanyId, string $imsBranchId, int $entryId, string $reason, ?string $date = null): string
    {
        return $this->inBranch($imsCompanyId, $imsBranchId, fn (LedgerBranch $ledger) => $this->guard(function () use ($ledger, $entryId, $reason, $date): string {
            $entry = JournalEntry::query()->whereKey($entryId)->where('branch_id', $ledger->id)->first()
                ?? throw new RuleViolation('payroll_entry_missing', __('The payroll voucher was not found in this branch.'));

            if ($entry->origin_module !== PayrollService::ORIGIN) {
                throw new RuleViolation('payroll_entry_foreign', __('This voucher was not booked by payroll.'));
            }

            if ($entry->reversed_by_entry_id !== null) {
                return (string) JournalEntry::query()->whereKey($entry->reversed_by_entry_id)->value('voucher_number');
            }

            $on = max($date ?? now()->toDateString(), $entry->entry_date->toDateString());
            $this->ensurePeriodFor($on);

            return (string) app(JournalEntryService::class)->reverse($entry, mb_substr('Reversal of '.$entry->voucher_number.': '.$reason, 0, 1000), $on)->voucher_number;
        }));
    }

    /** Account code and name of each payroll role in the institute's books (for the guide / run screen). @return array<string, array{code: string, name: string}> */
    public function payrollAccounts(string $imsCompanyId): array
    {
        return $this->inCompany($imsCompanyId, fn () => $this->guard(fn () => collect(array_keys(self::PAYROLL_ACCOUNTS))
            ->mapWithKeys(function (string $role) {
                $a = $this->payrollAccount($role);

                return [$role => ['code' => (string) $a->account_code, 'name' => (string) $a->account_name]];
            })->all()));
    }

    /** Inside runAs(company). */
    private function payrollAccount(string $role): ChartOfAccount
    {
        [$packageRole, $imsRole, $code] = self::PAYROLL_ACCOUNTS[$role] ?? throw new AccountingException("Unknown payroll role {$role}.");
        $account = $packageRole !== null ? AccountRoles::account($packageRole) : null;

        if ($account === null && $imsRole !== null) {
            $id = AccountRole::query()->where('role', $imsRole)->orderBy('position')->value('chart_of_account_id');
            $account = $id !== null ? ChartOfAccount::query()->find($id) : null;
        }

        $account ??= ChartOfAccount::query()->where('account_code', $code)->where('is_group', false)->first();

        if ($account === null && $role === 'security') {
            $account = $this->createSecurityAccount($code);
        }

        if ($account === null || $account->is_group || ! $account->is_active) {
            throw new AccountingException("No active posting account plays the payroll \"{$role}\" role (default {$code}).");
        }

        return $account;
    }

    /** Package workaround: the school chart has no staff security deposit liability (2105 is the STUDENTS' one). */
    private function createSecurityAccount(string $code): ChartOfAccount
    {
        $parent = ChartOfAccount::query()->where('account_code', '2100')->where('is_group', true)->first()
            ?? ChartOfAccount::query()->where('account_code', '2103')->first()?->parent
            ?? throw new AccountingException('No current liabilities group (2100) to add the staff security deposits account under.');

        app(ChartOfAccountService::class)->create([
            'parent_id' => $parent->id, 'account_type_id' => AccountType::query()->findOrFail($parent->account_type_id)->id,
            'currency_id' => $parent->currency_id, 'account_code' => $code, 'account_name' => 'Staff Security Deposits Payable',
            'normal_balance' => $parent->normal_balance, 'is_group' => false, 'is_active' => true,
        ]);

        $account = ChartOfAccount::query()->where('account_code', $code)->firstOrFail();
        AccountRoles::set('ims.payroll.security', [$account->id]);

        return $account;
    }
}
