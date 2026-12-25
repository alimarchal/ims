<?php

namespace App\Services\Accounting\Concerns;

use Alimarchal\LaravelChartOfAccounts\Database\Seeders\AccountingAccountTypeSeeder;
use Alimarchal\LaravelChartOfAccounts\Database\Seeders\AccountingCurrencySeeder;
use Alimarchal\LaravelChartOfAccounts\Exceptions\AccountingException;
use Alimarchal\LaravelChartOfAccounts\Models\AccountingPeriod;
use Alimarchal\LaravelChartOfAccounts\Models\AccountRole;
use Alimarchal\LaravelChartOfAccounts\Models\AccountType;
use Alimarchal\LaravelChartOfAccounts\Models\Branch as LedgerBranch;
use Alimarchal\LaravelChartOfAccounts\Models\ChartOfAccount;
use Alimarchal\LaravelChartOfAccounts\Models\Company as LedgerCompany;
use Alimarchal\LaravelChartOfAccounts\Models\Currency;
use Alimarchal\LaravelChartOfAccounts\Models\JournalEntry;
use Alimarchal\LaravelChartOfAccounts\Models\VoucherType;
use Alimarchal\LaravelChartOfAccounts\Services\AccountingPeriodService;
use Alimarchal\LaravelChartOfAccounts\Services\BranchService;
use Alimarchal\LaravelChartOfAccounts\Services\ChartTemplateService;
use Alimarchal\LaravelChartOfAccounts\Services\CompanyService;
use Alimarchal\LaravelChartOfAccounts\Support\AccountRoles;
use App\Models\Platform\Setting;
use App\Services\Accounting\ChartMap;
use App\Support\Tenancy\CurrentTenant;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Books for every IMS institute and campus, created and repaired automatically (idempotent, safe to run any time):
 *  - one accounting company per IMS company (companies.accounting_company_id), school chart + `institute` template extras,
 *    fiscal year start from the IMS setting finance.fiscal_year_start_month (July by default);
 *  - one accounting branch per IMS branch (branches.accounting_branch_id) + its own voucher series (CRV-<CODE>, CPV-, BRV-, BPV-, JV-);
 *  - coa_api.md section 7 fixes: control accounts marked, bank role -> 1108, receivables roles, IMS account roles, monthly periods
 *    for every fiscal year that has (or will have) postings.
 */
trait ProvisionsBooks
{
    /** @var array<string, LedgerCompany> */
    private array $companyCache = [];

    /** @var array<string, LedgerBranch> */
    private array $branchCache = [];

    /** @var array<string, bool> company.month => covered */
    private array $periodCache = [];

    /** Books created by a transaction that was rolled back no longer exist: look them up again. */
    private function forgetBooks(): void
    {
        $this->companyCache = [];
        $this->branchCache = [];
        $this->periodCache = [];
    }

    public function ensureCompany(string $imsCompanyId): LedgerCompany
    {
        if (isset($this->companyCache[$imsCompanyId])) {
            return $this->companyCache[$imsCompanyId];
        }

        $mapped = DB::table('companies')->where('id', $imsCompanyId)->value('accounting_company_id');

        if ($mapped !== null && ($company = LedgerCompany::query()->find($mapped)) !== null) {
            return $this->companyCache[$imsCompanyId] = $company;
        }

        return $this->companyCache[$imsCompanyId] = DB::transaction(function () use ($imsCompanyId): LedgerCompany {
            $row = DB::table('companies')->where('id', $imsCompanyId)->lockForUpdate()->first(['id', 'name', 'short_name', 'slug', 'email', 'phone', 'address', 'accounting_company_id']);

            abort_if($row === null, 404);

            if ($row->accounting_company_id !== null && ($company = LedgerCompany::query()->find($row->accounting_company_id)) !== null) {
                return $company;
            }

            $this->ensureGlobalReferenceData();
            $company = $this->guard(fn () => app(CompanyService::class)->create([
                'code' => $this->uniqueCompanyCode((string) ($row->slug ?: $row->short_name ?: $row->name)),
                'name' => mb_substr((string) $row->name, 0, 255),
                'email' => $row->email ?: null,
                'phone' => $row->phone ? mb_substr((string) $row->phone, 0, 50) : null,
                'address' => $row->address,
                'fiscal_year_start_month' => $this->fiscalStartMonth($imsCompanyId),
            ], seed: true));

            DB::table('companies')->where('id', $imsCompanyId)->update(['accounting_company_id' => $company->id]);

            $this->companies->runAs($company, function () use ($company, $imsCompanyId): void {
                // The seeder opens ONE period for the whole current fiscal year; IMS works with monthly periods (month-end close).
                foreach (AccountingPeriod::query()->get() as $period) {
                    if (! JournalEntry::query()->whereDate('entry_date', '>=', $period->start_date)->whereDate('entry_date', '<=', $period->end_date)->exists()) {
                        app(AccountingPeriodService::class)->delete($period);
                    }
                }

                $this->repairBooks($company, $imsCompanyId);
            });

            return $company;
        });
    }

    public function ensureBranch(string $imsCompanyId, string $imsBranchId): LedgerBranch
    {
        $key = $imsCompanyId.'|'.$imsBranchId;

        if (isset($this->branchCache[$key])) {
            return $this->branchCache[$key];
        }

        $company = $this->ensureCompany($imsCompanyId);

        return $this->branchCache[$key] = $this->companies->runAs($company, function () use ($imsCompanyId, $imsBranchId): LedgerBranch {
            $row = DB::table('branches')->where('company_id', $imsCompanyId)->where('id', $imsBranchId)->first(['id', 'code', 'name', 'city', 'phone', 'address', 'is_main', 'is_active', 'deleted_at', 'accounting_branch_id']);

            abort_if($row === null, 404);

            $branch = $row->accounting_branch_id !== null ? LedgerBranch::query()->find($row->accounting_branch_id) : null;

            if ($branch === null) {
                $branch = DB::transaction(function () use ($row): LedgerBranch {
                    $locked = DB::table('branches')->where('id', $row->id)->lockForUpdate()->value('accounting_branch_id');

                    if ($locked !== null && ($found = LedgerBranch::query()->find($locked)) !== null) {
                        return $found;
                    }

                    $branch = $this->guard(fn () => app(BranchService::class)->create([
                        'code' => $this->uniqueBranchCode((string) $row->code),
                        'name' => mb_substr((string) $row->name, 0, 120),
                        'city' => $row->city ? mb_substr((string) $row->city, 0, 80) : null,
                        'phone' => $row->phone ? mb_substr((string) $row->phone, 0, 50) : null,
                        'address' => $row->address ? mb_substr((string) $row->address, 0, 255) : null,
                        'is_head_office' => (bool) $row->is_main,
                        'is_active' => (bool) $row->is_active && $row->deleted_at === null,
                    ]));

                    DB::table('branches')->where('id', $row->id)->update(['accounting_branch_id' => $branch->id]);

                    return $branch;
                });
            } else {
                $active = (bool) $row->is_active && $row->deleted_at === null;

                if ($branch->name !== mb_substr((string) $row->name, 0, 120) || (bool) $branch->is_active !== $active) {
                    $branch->forceFill(['name' => mb_substr((string) $row->name, 0, 120), 'is_active' => $active])->save();
                }
            }

            $this->ensureBranchVouchers($branch);

            return $branch;
        });
    }

    /**
     * Provision (or repair) the books of one institute and all its campuses. Returns a short report.
     *
     * @return array{company: string, branches: int, periods: int}
     */
    public function provision(string $imsCompanyId): array
    {
        $company = $this->ensureCompany($imsCompanyId);
        $branches = DB::table('branches')->where('company_id', $imsCompanyId)->pluck('id');

        $this->companies->runAs($company, fn () => $this->repairBooks($company, $imsCompanyId));

        foreach ($branches as $branchId) {
            $this->ensureBranch($imsCompanyId, (string) $branchId);
        }

        return [
            'company' => (string) $company->code,
            'branches' => $branches->count(),
            'periods' => $this->companies->runAs($company, fn () => AccountingPeriod::query()->count()),
        ];
    }

    /** Must run inside runAs($company). */
    private function repairBooks(LedgerCompany $company, string $imsCompanyId): void
    {
        DB::transaction(function (): void {
            // 1. The IMS extras of the chart (fee heads, expense categories, refunds clearing).
            $this->guard(fn () => app(ChartTemplateService::class)->apply('institute'));

            // 2. Control accounts (the seeder leaves them unmarked: invoices would fail with "no receivables control account").
            foreach (ChartMap::CONTROL as $code => $type) {
                $account = ChartOfAccount::query()->where('account_code', $code)->where('is_group', false)->first();

                if ($account !== null && $account->control_type === null) {
                    $account->forceFill(['control_type' => $type])->save();
                }
            }

            // 3. Package roles: bank -> 1108 (the school chart's 1102 is a group), receivables -> 1104 + 1103.
            foreach (ChartMap::PACKAGE_ROLES as $role => $codes) {
                $this->setRoleCodes($role, $codes, overwrite: $role === 'bank' ? $this->roleIsGroup('bank') : false);
            }

            // 4. IMS roles (fee heads, money in/out categories, concession, refunds clearing).
            foreach (ChartMap::ROLES as $role => $code) {
                $this->setRoleCodes($role, [$code], overwrite: false);
            }

            AccountRoles::flush();
        });

        // 5. Monthly periods for every fiscal year with (possible) postings: earliest IMS money date .. next fiscal year.
        $earliest = app(CurrentTenant::class)->withoutTenancy(fn () => collect([
            DB::table('invoices')->where('company_id', $imsCompanyId)->where('status', '<>', 'scheduled')->min('issue_date'),
            DB::table('payments')->where('company_id', $imsCompanyId)->min('received_on'),
        ])->filter()->min());

        $from = CarbonImmutable::parse($earliest ?? now()->subYear())->startOfMonth();
        $to = CarbonImmutable::now()->addYear();
        $start = $this->fiscalYearStart($from, (int) $company->fiscal_year_start_month);

        while ($start->lte($to)) {
            $this->ensureFiscalYear($start);
            $start = $start->addYear();
        }
    }

    /** An open (or closed) period covering $date, creating the months of its fiscal year when nothing covers it. Inside runAs. */
    protected function ensurePeriodFor(string $date): void
    {
        $company = $this->companies->get();
        $key = $company->id.'|'.substr($date, 0, 7);

        if (isset($this->periodCache[$key])) {
            return;
        }

        if (! AccountingPeriod::query()->whereDate('start_date', '<=', $date)->whereDate('end_date', '>=', $date)->exists()) {
            $this->ensureFiscalYear($this->fiscalYearStart(CarbonImmutable::parse($date), (int) $company->fiscal_year_start_month));
        }

        $this->periodCache[$key] = true;
    }

    /** Inside runAs. */
    protected function monthClosed(string $date): bool
    {
        return AccountingPeriod::query()->whereDate('start_date', '<=', $date)->whereDate('end_date', '>=', $date)->where('status', '!=', 'open')->exists();
    }

    private function ensureFiscalYear(CarbonImmutable $start): void
    {
        for ($i = 0; $i < 12; $i++) {
            $month = $start->addMonthsNoOverflow($i);
            $end = $month->endOfMonth();

            $covered = AccountingPeriod::query()->whereDate('start_date', '<=', $end->toDateString())->whereDate('end_date', '>=', $month->toDateString())->exists();

            if (! $covered) {
                $this->guard(fn () => app(AccountingPeriodService::class)->create([
                    'name' => $month->format('F Y'),
                    'start_date' => $month->toDateString(),
                    'end_date' => $end->toDateString(),
                ]));
            }
        }
    }

    private function fiscalYearStart(CarbonImmutable $date, int $startMonth): CarbonImmutable
    {
        $startMonth = max(1, min(12, $startMonth));
        $start = $date->startOfMonth()->setMonth($startMonth)->startOfMonth();

        return $start->gt($date) ? $start->subYear() : $start;
    }

    /** Branch voucher series: CRV-<CODE> etc. (the package numbers vouchers per type, company wide). Inside runAs. */
    private function ensureBranchVouchers(LedgerBranch $branch): void
    {
        foreach (ChartMap::BRANCH_VOUCHERS as $base => $name) {
            $code = $this->branchVoucherCode($base, $branch);

            if (! VoucherType::query()->where('code', $code)->exists()) {
                VoucherType::query()->create([
                    'code' => $code, 'name' => $name.' — '.$branch->code, 'prefix' => $code,
                    'description' => $name.' of branch '.$branch->name.' (IMS)', 'format' => VoucherType::DEFAULT_FORMAT,
                    'reset' => VoucherType::RESET_YEARLY, 'is_active' => true, 'is_system' => true,
                ]);
            }
        }
    }

    protected function branchVoucherCode(string $base, LedgerBranch $branch): string
    {
        return mb_substr($base.'-'.$branch->code, 0, 20);
    }

    protected function voucherTypeId(string $base, LedgerBranch $branch): int
    {
        return (int) VoucherType::query()->where('code', $this->branchVoucherCode($base, $branch))->value('id');
    }

    /** @param list<string> $codes */
    private function setRoleCodes(string $role, array $codes, bool $overwrite): void
    {
        if (! $overwrite && AccountRole::query()->where('role', $role)->exists()) {
            return;
        }

        $ids = ChartOfAccount::query()->whereIn('account_code', $codes)->where('is_group', false)->pluck('id', 'account_code');
        $ordered = collect($codes)->map(fn ($code) => $ids[$code] ?? null)->filter()->values()->all();

        if ($ordered !== []) {
            AccountRoles::set($role, $ordered);
        }
    }

    private function roleIsGroup(string $role): bool
    {
        $ids = AccountRole::query()->where('role', $role)->pluck('chart_of_account_id');

        return $ids->isEmpty() || ChartOfAccount::query()->whereIn('id', $ids)->where('is_group', true)->exists();
    }

    /** The account playing an IMS or package role in the current company. Inside runAs. */
    protected function roleAccount(string $role): ChartOfAccount
    {
        $id = AccountRole::query()->where('role', $role)->orderBy('position')->value('chart_of_account_id');
        $account = $id !== null ? ChartOfAccount::query()->find($id) : null;

        if ($account === null && isset(ChartMap::ROLES[$role])) {
            $account = ChartOfAccount::query()->where('account_code', ChartMap::ROLES[$role])->first();

            if ($account === null) {   // an account newer than this institute's chart
                app(ChartTemplateService::class)->apply('institute');
                $account = ChartOfAccount::query()->where('account_code', ChartMap::ROLES[$role])->first();
            }
        }

        if ($account === null && in_array($role, ['cash', 'bank'], true)) {
            $account = AccountRoles::account($role);
        }

        return $account ?? throw new AccountingException("No account plays the \"{$role}\" role: set it under Chart of accounts.");
    }

    private function ensureGlobalReferenceData(): void
    {
        if (! AccountType::query()->exists()) {
            app(AccountingAccountTypeSeeder::class)->run();
        }

        if (! Currency::query()->where('is_base', true)->exists()) {
            app(AccountingCurrencySeeder::class)->run();
        }
    }

    private function fiscalStartMonth(string $imsCompanyId): int
    {
        $month = (int) Setting::lookup('finance.fiscal_year_start_month', 7, $imsCompanyId, null);

        return $month >= 1 && $month <= 12 ? $month : 7;
    }

    private function uniqueCompanyCode(string $seed): string
    {
        $base = mb_substr(strtoupper(preg_replace('/[^A-Za-z0-9_-]+/', '-', Str::ascii($seed)) ?: 'IMS'), 0, 24);
        $base = trim($base, '-') ?: 'IMS';
        $code = $base;

        for ($i = 2; LedgerCompany::query()->where('code', $code)->exists(); $i++) {
            $code = mb_substr($base, 0, 24).'-'.$i;
        }

        return $code;
    }

    /** Inside runAs. */
    private function uniqueBranchCode(string $seed): string
    {
        $base = mb_substr(strtoupper(preg_replace('/[^A-Za-z0-9_-]+/', '', Str::ascii($seed)) ?: 'BR'), 0, 12);
        $code = $base;

        for ($i = 2; LedgerBranch::query()->where('code', $code)->exists(); $i++) {
            $code = $base.$i;
        }

        return $code;
    }
}
