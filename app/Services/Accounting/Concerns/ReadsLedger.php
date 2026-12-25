<?php

namespace App\Services\Accounting\Concerns;

use Alimarchal\LaravelChartOfAccounts\Actions\CloseAccountingPeriodAction;
use Alimarchal\LaravelChartOfAccounts\Actions\ReopenAccountingPeriodAction;
use Alimarchal\LaravelChartOfAccounts\Models\AccountingPeriod;
use Alimarchal\LaravelChartOfAccounts\Models\AccountType;
use Alimarchal\LaravelChartOfAccounts\Models\Attachment;
use Alimarchal\LaravelChartOfAccounts\Models\Branch as LedgerBranch;
use Alimarchal\LaravelChartOfAccounts\Models\ChartOfAccount;
use Alimarchal\LaravelChartOfAccounts\Models\Company as LedgerCompany;
use Alimarchal\LaravelChartOfAccounts\Models\JournalEntry;
use Alimarchal\LaravelChartOfAccounts\Reports\BalanceSheetReport;
use Alimarchal\LaravelChartOfAccounts\Reports\BankBookReport;
use Alimarchal\LaravelChartOfAccounts\Reports\CashBookReport;
use Alimarchal\LaravelChartOfAccounts\Reports\GeneralLedgerReport;
use Alimarchal\LaravelChartOfAccounts\Reports\IncomeStatementReport;
use Alimarchal\LaravelChartOfAccounts\Reports\TrialBalanceReport;
use Alimarchal\LaravelChartOfAccounts\Services\ChartOfAccountService;
use Alimarchal\LaravelChartOfAccounts\Support\AmountInWords;
use Alimarchal\LaravelChartOfAccounts\Support\Money;
use App\Exceptions\RuleViolation;
use App\Services\Accounting\AccountingScope;
use App\Services\Accounting\ChartMap;
use App\Support\Database\Sql;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

/**
 * Read side for the accountant screens: home KPIs, vouchers, chart, periods and the reports. Every read runs inside inScope(), so the
 * package's report classes see exactly the scope's branch (CurrentBranch::reportIds) and nothing else; lists add an explicit
 * branch filter as well; single objects (a voucher, an attachment) are checked against the scope and answer 404 outside it.
 */
trait ReadsLedger
{
    public const REPORTS = ['trial-balance', 'income-statement', 'balance-sheet', 'cash-book', 'bank-book', 'general-ledger', 'receivables'];

    private const LEDGER_LINES = 5000;

    /** @return array<string, mixed> */
    public function home(AccountingScope $scope): array
    {
        return $this->inScope($scope, function (array $branchIds) use ($scope): array {
            $today = CarbonImmutable::today();
            $from = $today->startOfMonth()->toDateString();
            $kpis = $this->kpis($today->toDateString(), $from);

            $trend = [];
            for ($i = 5; $i >= 0; $i--) {
                $month = $today->subMonthsNoOverflow($i)->startOfMonth();
                [$income, $expense] = $this->incomeExpense($month->toDateString(), $month->endOfMonth()->toDateString());
                $trend[] = ['month' => $month->format('Y-m'), 'income' => $income, 'expense' => $expense];
            }

            $comparison = [];
            if ($scope->consolidated) {
                foreach ($scope->branchIds as $imsBranchId) {
                    $branch = $this->ensureBranch($scope->companyId, $imsBranchId);
                    $comparison[] = ['branch' => $branch->name, 'code' => $branch->code] + $this->withBranch($branch, fn () => $this->kpis($today->toDateString(), $from));
                }
            }

            return [
                'kpis' => $kpis,
                'trend' => $trend,
                'comparison' => $comparison,
                'recent' => $this->voucherRows($this->voucherQuery($scope, $branchIds, [])->limit(6)->get()),
            ];
        });
    }

    /** @return array{cash: string, bank: string, income: string, expense: string, net: string, receivable: string} */
    private function kpis(string $asOf, string $monthFrom): array
    {
        $gl = app(GeneralLedgerReport::class);
        $balance = fn (array $ids) => $ids === [] ? 0 : Money::toCents(number_format($gl->totals(['account_ids' => $ids, 'date_to' => $asOf])['closing_balance'], 2, '.', ''));
        $cash = $balance(app(CashBookReport::class)->accountIds());
        $bank = $balance(app(BankBookReport::class)->accountIds());
        $receivable = $balance(ChartOfAccount::query()->where('control_type', 'receivables')->pluck('id')->map(fn ($id) => (int) $id)->all());
        [$income, $expense] = $this->incomeExpense($monthFrom, $asOf);

        return [
            'cash' => Money::fromCents($cash), 'bank' => Money::fromCents($bank), 'receivable' => Money::fromCents($receivable),
            'income' => $income, 'expense' => $expense, 'net' => Money::fromCents(Money::toCents($income) - Money::toCents($expense)),
        ];
    }

    /** @return array{0: string, 1: string} income, expense of the period (closing entries excluded) */
    private function incomeExpense(string $from, string $to): array
    {
        $income = 0;
        $expense = 0;

        foreach (app(IncomeStatementReport::class)->rows(['date_from' => $from, 'date_to' => $to]) as $row) {
            $cents = Money::toCents((string) $row->balance);
            $row->normal_balance === 'credit' ? $income += $cents : $expense += $cents;
        }

        return [Money::fromCents($income), Money::fromCents($expense)];
    }

    /**
     * @param  array<string, mixed>  $filters  q, type (CRV|CPV|BRV|BPV|JV), from, to, origin (manual|fees)
     * @return array{data: list<array<string, mixed>>, meta: array<string, int>}
     */
    public function vouchers(AccountingScope $scope, array $filters, int $page = 1, int $perPage = 25): array
    {
        return $this->inScope($scope, function (array $branchIds) use ($scope, $filters, $page, $perPage): array {
            $query = $this->voucherQuery($scope, $branchIds, $filters);
            $total = (clone $query)->getCountForPagination();
            $rows = $this->voucherRows($query->forPage($page, $perPage)->get());

            return ['data' => $rows, 'meta' => ['current_page' => $page, 'per_page' => $perPage, 'total' => $total,
                'from' => $rows === [] ? null : ($page - 1) * $perPage + 1, 'to' => $rows === [] ? null : ($page - 1) * $perPage + count($rows), 'last_page' => max(1, (int) ceil($total / $perPage))]];
        });
    }

    /** @param list<int> $branchIds */
    private function voucherQuery(AccountingScope $scope, array $branchIds, array $filters)
    {
        $q = trim((string) ($filters['q'] ?? ''));

        $manual = "(je.idempotency_key LIKE 'ims:%' OR rev.idempotency_key LIKE 'ims:%')";

        return DB::table('accounting_journal_entries as je')
            ->leftJoin('accounting_voucher_types as vt', 'vt.id', '=', 'je.voucher_type_id')
            ->leftJoin('accounting_branches as b', 'b.id', '=', 'je.branch_id')
            ->leftJoin('accounting_journal_entries as rev', 'rev.id', '=', 'je.reverses_entry_id')
            ->where('je.company_id', $this->companies->id())
            ->where('je.status', 'posted')
            ->when(! $scope->consolidated, fn ($query) => $query->whereIn('je.branch_id', $branchIds))
            ->when($filters['from'] ?? null, fn ($query, $d) => $query->where('je.entry_date', '>=', $d))
            ->when($filters['to'] ?? null, fn ($query, $d) => $query->where('je.entry_date', '<=', $d))
            ->when($filters['type'] ?? null, fn ($query, $t) => $query->where(fn ($w) => $w->where('vt.code', $t)->orWhere('vt.code', 'like', $t.'-%')))
            ->when(($filters['origin'] ?? null) === 'manual', fn ($query) => $query->whereRaw($manual))
            ->when(($filters['origin'] ?? null) === 'fees', fn ($query) => $query->whereRaw("NOT {$manual}"))
            ->when($q !== '', fn ($query) => $query->where(fn ($w) => $w->where('je.voucher_number', Sql::ilike(), '%'.addcslashes($q, '%_\\').'%')
                ->orWhere('je.reference', Sql::ilike(), '%'.addcslashes($q, '%_\\').'%')->orWhere('je.description', Sql::ilike(), '%'.addcslashes($q, '%_\\').'%')
                ->orWhereIn('je.id', fn ($s) => $s->select('journal_entry_id')->from('accounting_party_documents')->whereNotNull('journal_entry_id')->where('reference', Sql::ilike(), '%'.addcslashes($q, '%_\\').'%'))
                ->orWhereIn('je.id', fn ($s) => $s->select('journal_entry_id')->from('accounting_party_payments')->whereNotNull('journal_entry_id')->where('reference', Sql::ilike(), '%'.addcslashes($q, '%_\\').'%'))))
            ->orderByDesc('je.entry_date')->orderByDesc('je.id')
            ->select(['je.id', 'je.voucher_number', 'je.entry_date', 'je.reference', 'je.description', 'je.source_document_type', 'je.reverses_entry_id', 'je.reversed_by_entry_id',
                'vt.code as type_code', 'b.name as branch_name', 'b.code as branch_code'])
            ->selectRaw("{$manual} AS is_manual")
            ->selectSub(fn ($s) => $s->from('accounting_journal_entry_lines')->whereColumn('journal_entry_id', 'je.id')->selectRaw('COALESCE(SUM(base_debit), 0)'), 'amount');
    }

    /**
     * The ledger numbers its documents itself (INV-2026-00001); people know the institute's number (INV-MAIN-26-000799), which the
     * document keeps as its reference.
     *
     * @param  list<int>  $entryIds
     * @return array<int, array{0: string, 1: string}> journal entry => [ledger number, institute number]
     */
    private function ownNumbers(array $entryIds): array
    {
        $out = [];
        foreach (['accounting_party_documents', 'accounting_party_payments'] as $table) {
            foreach (DB::table($table)->where('company_id', $this->companies->id())->whereIn('journal_entry_id', $entryIds)->whereNotNull('reference')->get(['journal_entry_id', 'number', 'reference']) as $d) {
                $out[(int) $d->journal_entry_id] = [(string) $d->number, (string) $d->reference];
            }
        }

        return $out;
    }

    /**
     * @param  array<string, mixed>  $voucher
     * @param  array{0: string, 1: string}|null  $own
     * @return array<string, mixed>
     */
    private function withOwnNumber(array $voucher, ?array $own): array
    {
        foreach ($own === null ? [] : ['reference', 'description'] as $key) {
            $voucher[$key] = $voucher[$key] === null ? null : str_replace($own[0], $own[1], $voucher[$key]);
        }

        return $voucher;
    }

    /** @return list<array<string, mixed>> */
    private function voucherRows(Collection $rows): array
    {
        $own = $this->ownNumbers($rows->pluck('id')->merge($rows->pluck('reverses_entry_id'))->filter()->all());

        return $rows->map(fn ($row) => $this->withOwnNumber($this->voucherRow($row), $own[$row->id] ?? $own[$row->reverses_entry_id] ?? null))->all();
    }

    /** @return array<string, mixed> */
    private function voucherRow(object $row): array
    {
        return [
            'number' => $row->voucher_number, 'date' => substr((string) $row->entry_date, 0, 10), 'type' => explode('-', (string) $row->type_code)[0] ?: 'JV',
            'reference' => $row->reference, 'description' => $row->description, 'amount' => Money::fromCents(Money::toCents((string) $row->amount)),
            'branch' => $row->branch_name, 'origin' => $row->is_manual ? 'manual' : 'fees', 'doc' => $row->is_manual ? null : $row->source_document_type,
            'reversed' => $row->reversed_by_entry_id !== null, 'is_reversal' => $row->reverses_entry_id !== null,
        ];
    }

    /** @return array<string, mixed> */
    public function voucher(AccountingScope $scope, string $number): array
    {
        return $this->inScope($scope, function (array $branchIds) use ($scope, $number): array {
            $entry = $this->findVoucher($scope, $branchIds, $number);
            $entry->load(['lines.account', 'voucherType', 'branch']);
            $reversedBy = $entry->reversed_by_entry_id ? JournalEntry::query()->whereKey($entry->reversed_by_entry_id)->value('voucher_number') : null;
            $reverses = $entry->reverses_entry_id ? JournalEntry::query()->whereKey($entry->reverses_entry_id)->value('voucher_number') : null;
            $amount = $entry->lines->sum(fn ($l) => Money::toCents((string) $l->base_debit));
            $users = DB::table('users')->whereIn('id', array_filter([$entry->created_by, $entry->posted_by]))->pluck('name', 'id');
            $source = DB::table('acc_postings')->where(fn ($q) => $q->where('journal_entry_id', $entry->id)
                ->orWhereIn('accounting_document_id', fn ($s) => $s->select('id')->from('accounting_party_documents')->where('journal_entry_id', $entry->id))
                ->orWhereIn('accounting_payment_id', fn ($s) => $s->select('id')->from('accounting_party_payments')->where('journal_entry_id', $entry->id)))
                ->first(['source_type', 'source_id']);

            $own = $this->ownNumbers(array_filter([$entry->id, $entry->reverses_entry_id]));

            return $this->withOwnNumber([
                'number' => $entry->voucher_number, 'date' => $entry->entry_date->toDateString(), 'type' => explode('-', (string) $entry->voucherType?->code)[0] ?: 'JV',
                'type_name' => (string) $entry->voucherType?->name, 'reference' => $entry->reference, 'description' => $entry->description,
                'branch' => $entry->branch?->name, 'branch_id' => $entry->branch_id ? DB::table('branches')->where('company_id', $scope->companyId)->where('accounting_branch_id', $entry->branch_id)->value('id') : null,
                'origin' => $this->isManual($entry) ? 'manual' : 'fees', 'doc' => $this->isManual($entry) ? null : $entry->source_document_type,
                'amount' => Money::fromCents($amount), 'amount_words' => AmountInWords::convert(Money::fromCents($amount), 'PKR', (string) config('accounting.pdf.number_system', 'south_asian')),
                'lines' => $entry->lines->sortBy('line_no')->values()->map(fn ($l) => [
                    'code' => $l->account?->account_code, 'account' => $l->account?->account_name, 'description' => $l->description,
                    'debit' => Money::fromCents(Money::toCents((string) $l->base_debit)), 'credit' => Money::fromCents(Money::toCents((string) $l->base_credit)),
                ])->all(),
                'created_by' => $users[$entry->created_by] ?? null, 'posted_at' => $entry->posted_at?->toIso8601String(),
                'reversed_by' => $reversedBy, 'reverses' => $reverses,
                'can_reverse' => str_starts_with((string) $entry->idempotency_key, 'ims:') && $entry->reversed_by_entry_id === null && $entry->reverses_entry_id === null,
                'source' => $source ? ['type' => $source->source_type, 'id' => $source->source_id] : null,
                'attachments' => Attachment::query()->where('attachable_type', $entry->getMorphClass())->where('attachable_id', $entry->id)
                    ->get(['id', 'original_name', 'size'])->map(fn ($a) => ['id' => (int) $a->id, 'name' => $a->original_name, 'size' => (int) $a->size])->all(),
            ], $own[$entry->id] ?? $own[$entry->reverses_entry_id] ?? null);
        });
    }

    /** Posted by an accountant on these screens (or the reversal of such a voucher); everything else comes from billing. */
    protected function isManual(JournalEntry $entry): bool
    {
        if (str_starts_with((string) $entry->idempotency_key, 'ims:')) {
            return true;
        }

        return $entry->reverses_entry_id !== null && str_starts_with((string) JournalEntry::query()->whereKey($entry->reverses_entry_id)->value('idempotency_key'), 'ims:');
    }

    /** @param list<int> $branchIds */
    protected function findVoucher(AccountingScope $scope, array $branchIds, string $number): JournalEntry
    {
        $entry = JournalEntry::query()->where('voucher_number', $number)->where('status', 'posted')->first();

        // Outside the scope (another branch, or an unallocated entry for a branch user) = does not exist.
        if ($entry === null || (! $scope->consolidated && ! in_array((int) $entry->branch_id, $branchIds, true))) {
            throw new NotFoundHttpException;
        }

        return $entry;
    }

    /** @return array{path: string, disk: string, name: string, mime: string} */
    public function attachment(AccountingScope $scope, string $number, int $attachmentId): array
    {
        return $this->inScope($scope, function (array $branchIds) use ($scope, $number, $attachmentId): array {
            $entry = $this->findVoucher($scope, $branchIds, $number);
            $file = Attachment::query()->where('attachable_type', $entry->getMorphClass())->where('attachable_id', $entry->id)->whereKey($attachmentId)->first()
                ?? throw new NotFoundHttpException;

            return ['path' => (string) $file->path, 'disk' => (string) $file->disk, 'name' => (string) $file->original_name, 'mime' => (string) $file->mime_type];
        });
    }

    /** Chart of accounts with balances in the scope. @return list<array<string, mixed>> */
    public function chart(AccountingScope $scope): array
    {
        return $this->inScope($scope, function (): array {
            $balances = app(TrialBalanceReport::class)->rows(['as_of_date' => now()->toDateString()])->keyBy('account_id');
            $accounts = ChartOfAccount::query()->with('accountType:id,code,name,normal_balance')->orderBy('account_code')->get();
            $children = $accounts->groupBy('parent_id');
            $rows = [];
            $walk = function ($parentId, int $depth) use (&$walk, &$rows, $children, $balances): int {
                $sum = 0;

                foreach ($children->get($parentId, collect()) as $account) {
                    $own = Money::toCents((string) ($balances[$account->id]->balance ?? '0')) * ($account->normal_balance === $account->accountType?->normal_balance ? 1 : -1); // contra accounts lower their group
                    $index = count($rows);
                    $rows[] = null;
                    $total = $own + $walk($account->id, $depth + 1);
                    $rows[$index] = [
                        'code' => $account->account_code, 'name' => $account->account_name, 'type' => $account->accountType?->code,
                        'depth' => $depth, 'is_group' => (bool) $account->is_group, 'is_active' => (bool) $account->is_active,
                        'control' => $account->control_type, 'balance' => Money::fromCents($total),
                    ];
                    $sum += $total;
                }

                return $sum;
            };
            $walk(null, 0);

            return $rows;
        });
    }

    /** @param array{parent: string, name: string, code?: ?string} $data */
    public function addAccount(string $imsCompanyId, array $data): string
    {
        return $this->inCompany($imsCompanyId, fn () => $this->guard(function () use ($data): string {
            $parent = ChartOfAccount::query()->where('account_code', $data['parent'])->where('is_group', true)->first()
                ?? throw new RuleViolation('accounting_parent', __('Choose a group account to add the new account under.'));
            $code = trim((string) ($data['code'] ?? ''));

            if ($code === '') {
                // first free numeric code after the group's own code (5100 -> 5122 when 5101..5121 are taken)
                abort_unless(ctype_digit((string) $parent->account_code), 422, __('Enter a code for the new account.'));
                $taken = ChartOfAccount::query()->where('account_code', 'like', substr((string) $parent->account_code, 0, 1).'%')->pluck('account_code')->flip();
                $next = (int) $parent->account_code + 1;
                while ($taken->has((string) $next)) {
                    $next++;
                }
                $code = (string) $next;
            }

            if (ChartOfAccount::query()->where('account_code', $code)->exists()) {
                throw new RuleViolation('accounting_code_taken', __('Account code :code already exists.', ['code' => $code]));
            }

            $type = AccountType::query()->findOrFail($parent->account_type_id);
            app(ChartOfAccountService::class)->create([
                'parent_id' => $parent->id, 'account_type_id' => $type->id, 'currency_id' => $parent->currency_id, 'account_code' => $code,
                'account_name' => $data['name'], 'normal_balance' => $parent->normal_balance, 'is_group' => false, 'is_active' => true,
            ]);

            return $code;
        }));
    }

    /** Posting (non-group, active, non-control) accounts for pickers. @return list<array{code: string, name: string, type: string}> */
    public function postingAccounts(string $imsCompanyId): array
    {
        return $this->inCompany($imsCompanyId, fn () => ChartOfAccount::query()->with('accountType:id,code')->where('is_group', false)->where('is_active', true)
            ->whereNull('control_type')->orderBy('account_code')->get()
            ->map(fn ($a) => ['code' => $a->account_code, 'name' => $a->account_name, 'type' => (string) $a->accountType?->code])->all());
    }

    /** Group accounts (parents for a new account). @return list<array{code: string, name: string}> */
    public function groupAccounts(string $imsCompanyId): array
    {
        return $this->inCompany($imsCompanyId, fn () => ChartOfAccount::query()->where('is_group', true)->orderBy('account_code')->get(['account_code', 'account_name'])
            ->map(fn ($a) => ['code' => $a->account_code, 'name' => $a->account_name])->all());
    }

    /** @return list<array<string, mixed>> */
    public function periods(string $imsCompanyId): array
    {
        return $this->inCompany($imsCompanyId, function (LedgerCompany $company): array {
            $counts = DB::table('accounting_journal_entries')->where('company_id', $company->id)->where('status', 'posted')
                ->groupBy('accounting_period_id')->selectRaw('accounting_period_id, COUNT(*) AS n')->pluck('n', 'accounting_period_id');

            return AccountingPeriod::query()->orderByDesc('start_date')->get()->map(fn (AccountingPeriod $p) => [
                'key' => $p->start_date->format('Y-m'), 'name' => $p->name, 'start' => $p->start_date->toDateString(), 'end' => $p->end_date->toDateString(),
                'status' => $p->status, 'entries' => (int) ($counts[$p->id] ?? 0), 'closed_at' => $p->closed_at?->toIso8601String(),
            ])->all();
        });
    }

    public function closePeriod(string $imsCompanyId, string $month): void
    {
        $this->inCompany($imsCompanyId, fn () => $this->guard(fn () => app(CloseAccountingPeriodAction::class)->execute($this->periodByMonth($month))));
    }

    public function reopenPeriod(string $imsCompanyId, string $month, string $reason): void
    {
        $this->inCompany($imsCompanyId, fn () => $this->guard(fn () => app(ReopenAccountingPeriodAction::class)->execute($this->periodByMonth($month), $reason)));
    }

    private function periodByMonth(string $month): AccountingPeriod
    {
        abort_unless(preg_match('/^\d{4}-\d{2}$/', $month) === 1, 404);

        return AccountingPeriod::query()->whereDate('start_date', $month.'-01')->first() ?? throw new NotFoundHttpException;
    }

    /**
     * One report in the scope. Filters: from, to (dates), account (code; general ledger).
     *
     * @return array<string, mixed>
     */
    public function report(AccountingScope $scope, string $report, array $filters): array
    {
        abort_unless(in_array($report, self::REPORTS, true), 404);
        $to = $filters['to'] ?? now()->toDateString();
        $from = $filters['from'] ?? CarbonImmutable::parse($to)->startOfMonth()->toDateString();

        return $this->inScope($scope, fn (array $branchIds) => match ($report) {
            'trial-balance' => $this->trialBalance($from, $to),
            'income-statement' => $this->incomeStatement($from, $to),
            'balance-sheet' => $this->balanceSheet($to),
            'cash-book' => $this->moneyBook('cash', $from, $to),
            'bank-book' => $this->moneyBook('bank', $from, $to),
            'general-ledger' => $this->ledger($filters['account'] ?? null, $from, $to),
            'receivables' => $this->receivables($scope, $branchIds, $to),
        } + ['from' => $from, 'to' => $to]);
    }

    /** @return array<string, mixed> */
    private function trialBalance(string $from, string $to): array
    {
        $report = app(TrialBalanceReport::class);
        $rows = $report->rows(['as_of_date' => $to, 'hide_zero' => true]);

        return [
            'columns' => ['code', 'account', 'debit', 'credit'],
            'rows' => $rows->map(fn ($r) => ['code' => $r->account_code, 'account' => $r->account_name, 'debit' => $r->debit_balance, 'credit' => $r->credit_balance])->values()->all(),
            'totals' => ['debit' => Money::fromCents($rows->sum(fn ($r) => Money::toCents($r->debit_balance))), 'credit' => Money::fromCents($rows->sum(fn ($r) => Money::toCents($r->credit_balance)))],
            'as_of' => true,
        ];
    }

    /** @return array<string, mixed> */
    private function incomeStatement(string $from, string $to): array
    {
        $rows = app(IncomeStatementReport::class)->rows(['date_from' => $from, 'date_to' => $to]);
        $income = $rows->where('normal_balance', 'credit');
        $expense = $rows->where('normal_balance', 'debit');
        $sum = fn ($set) => $set->sum(fn ($r) => Money::toCents((string) $r->balance));
        $map = fn ($set, string $section) => $set->map(fn ($r) => ['section' => $section, 'code' => $r->account_code, 'account' => $r->account_name, 'amount' => Money::fromCents(Money::toCents((string) $r->balance))])->values()->all();

        return [
            'columns' => ['section', 'code', 'account', 'amount'],
            'rows' => [...$map($income, 'income'), ...$map($expense, 'expense')],
            'totals' => ['income' => Money::fromCents($sum($income)), 'expense' => Money::fromCents($sum($expense)), 'net' => Money::fromCents($sum($income) - $sum($expense))],
        ];
    }

    /** @return array<string, mixed> */
    private function balanceSheet(string $to): array
    {
        $report = app(BalanceSheetReport::class);
        $rows = $report->rows(['as_of_date' => $to]);
        $section = fn ($r) => match (strtolower((string) $r->account_type)) {
            'asset', 'assets' => 'assets', 'liability', 'liabilities' => 'liabilities', default => 'equity'
        };
        $totals = $report->totals(['as_of_date' => $to], $rows);

        return [
            'columns' => ['section', 'code', 'account', 'amount'],
            // a contra account (accumulated depreciation, owner drawings) lowers its side
            'rows' => $rows->map(fn ($r) => ['section' => $section($r), 'code' => $r->account_code, 'account' => $r->account_name, 'amount' => Money::fromCents(($r->normal_balance === $r->type_normal_balance ? 1 : -1) * Money::toCents((string) $r->balance))])
                ->sortBy(fn ($r) => array_search($r['section'], ['assets', 'liabilities', 'equity'], true).'-'.($r['code'] ?: 'z'), SORT_STRING)->values()->all(),
            'totals' => ['assets' => number_format((float) $totals['assets'], 2, '.', ''), 'liabilities_equity' => number_format((float) $totals['liabilities_and_equity'], 2, '.', ''), 'difference' => number_format((float) $totals['difference'], 2, '.', '')],
            'as_of' => true,
        ];
    }

    /** Cash / bank book with opening balance and running balance. @return array<string, mixed> */
    private function moneyBook(string $which, string $from, string $to): array
    {
        $ids = $which === 'cash' ? app(CashBookReport::class)->accountIds() : app(BankBookReport::class)->accountIds();

        return $this->ledgerRows($ids, $from, $to);
    }

    /** @return array<string, mixed> */
    private function ledger(?string $code, string $from, string $to): array
    {
        $account = $code ? ChartOfAccount::query()->where('account_code', $code)->first() : null;

        if ($account === null) {
            return ['columns' => ['date', 'voucher', 'description', 'debit', 'credit', 'balance'], 'rows' => [], 'totals' => [], 'needs_account' => true];
        }

        $ids = app(ChartOfAccountService::class)->idsWithDescendants([$account->account_code]);

        return $this->ledgerRows($ids, $from, $to) + ['account' => ['code' => $account->account_code, 'name' => $account->account_name]];
    }

    /** @param list<int> $ids @return array<string, mixed> */
    private function ledgerRows(array $ids, string $from, string $to): array
    {
        $gl = app(GeneralLedgerReport::class);
        $opening = $ids === [] ? 0 : Money::toCents(number_format($gl->totals(['account_ids' => $ids, 'date_to' => CarbonImmutable::parse($from)->subDay()->toDateString()])['closing_balance'], 2, '.', ''));
        $running = $opening;
        $rows = [];
        $sum = $ids === [] ? ['total_debit' => 0, 'total_credit' => 0] : $gl->totals(['account_ids' => $ids, 'date_from' => $from, 'date_to' => $to]);
        $debit = Money::toCents(number_format($sum['total_debit'], 2, '.', ''));
        $credit = Money::toCents(number_format($sum['total_credit'], 2, '.', ''));
        $lines = $ids === [] ? [] : $gl->query(['account_ids' => $ids, 'date_from' => $from, 'date_to' => $to])->limit(self::LEDGER_LINES + 1)->get();

        foreach (collect($lines)->take(self::LEDGER_LINES) as $line) {
            $d = Money::toCents((string) $line->base_debit);
            $c = Money::toCents((string) $line->base_credit);
            $running += $d - $c;
            $rows[] = ['date' => substr((string) $line->entry_date, 0, 10), 'voucher' => $line->voucher_number, 'description' => $line->line_description ?: $line->journal_description,
                'debit' => Money::fromCents($d), 'credit' => Money::fromCents($c), 'balance' => Money::fromCents($running)];
        }

        return ['columns' => ['date', 'voucher', 'description', 'debit', 'credit', 'balance'], 'rows' => $rows,
            'totals' => ['opening' => Money::fromCents($opening), 'debit' => Money::fromCents($debit), 'credit' => Money::fromCents($credit), 'closing' => Money::fromCents($opening + $debit - $credit)],
            // the totals are always those of the whole period
            'cut' => count($lines) > self::LEDGER_LINES ? __('Only the first :n entries are listed. Choose a shorter period to see the rest.', ['n' => number_format(self::LEDGER_LINES)]) : null];
    }

    /**
     * Receivables ageing per student from the sub-ledger, limited to the scope's branches (the package's own ageing is company wide).
     *
     * @param  list<int>  $branchIds
     * @return array<string, mixed>
     */
    private function receivables(AccountingScope $scope, array $branchIds, string $asOf): array
    {
        $company = $this->companies->id();
        $inScope = fn ($q, string $col) => $scope->consolidated ? $q : $q->whereIn($col, $branchIds);
        $allocated = DB::table('accounting_party_allocations')->where('company_id', $company)->whereDate('allocated_on', '<=', $asOf)
            ->groupBy('document_id')->selectRaw('document_id, SUM(amount) AS amount')->pluck('amount', 'document_id');
        $creditUsed = DB::table('accounting_party_allocations')->where('company_id', $company)->whereNotNull('credit_document_id')->whereDate('allocated_on', '<=', $asOf)
            ->groupBy('credit_document_id')->selectRaw('credit_document_id AS id, SUM(amount) AS amount')->pluck('amount', 'id');
        $paymentUsed = DB::table('accounting_party_allocations')->where('company_id', $company)->whereNotNull('payment_id')->whereDate('allocated_on', '<=', $asOf)
            ->groupBy('payment_id')->selectRaw('payment_id AS id, SUM(amount) AS amount')->pluck('amount', 'id');
        $buckets = ['not_due', 'days_1_30', 'days_31_60', 'days_61_90', 'over_90', 'unapplied'];
        $parties = [];
        $add = function (int $party, string $bucket, int $cents) use (&$parties, $buckets): void {
            $parties[$party] ??= array_fill_keys($buckets, 0);
            $parties[$party][$bucket] += $cents;
        };
        $asOfDay = CarbonImmutable::parse($asOf);

        $docs = $inScope(DB::table('accounting_party_documents')->where('company_id', $company)->where('status', 'posted')->whereDate('issue_date', '<=', $asOf), 'branch_id')
            ->get(['id', 'party_id', 'kind', 'due_date', 'total']);
        // a closed day or a shifted schedule moves the due date after posting: the fee invoice itself has the date everybody sees
        $due = DB::table('acc_postings as p')->join('invoices as i', 'i.id', '=', 'p.source_id')->where('p.source_type', 'invoice')->where('p.status', 'posted')
            ->whereIn('p.accounting_document_id', DB::table('accounting_party_documents')->select('id')->where('company_id', $company))->pluck('i.due_date', 'p.accounting_document_id');
        foreach ($docs as $doc) {
            if ($doc->kind === 'invoice') {
                $open = Money::toCents((string) $doc->total) - Money::toCents((string) ($allocated[$doc->id] ?? 0));
                if ($open !== 0) {
                    $days = (int) CarbonImmutable::parse($due[$doc->id] ?? $doc->due_date)->diffInDays($asOfDay, false);
                    $add((int) $doc->party_id, match (true) {
                        $days <= 0 => 'not_due', $days <= 30 => 'days_1_30', $days <= 60 => 'days_31_60', $days <= 90 => 'days_61_90', default => 'over_90'
                    }, $open);
                }
            } elseif ($doc->kind === 'credit_note') {
                $left = Money::toCents((string) $doc->total) - Money::toCents((string) ($creditUsed[$doc->id] ?? 0));
                if ($left !== 0) {
                    $add((int) $doc->party_id, 'unapplied', -$left);
                }
            }
        }

        $payments = $inScope(DB::table('accounting_party_payments')->where('company_id', $company)->where('status', 'posted')->where('kind', 'receipt')->whereDate('payment_date', '<=', $asOf), 'branch_id')
            ->get(['id', 'party_id', 'amount']);
        foreach ($payments as $payment) {
            $left = Money::toCents((string) $payment->amount) - Money::toCents((string) ($paymentUsed[$payment->id] ?? 0));
            if ($left !== 0) {
                $add((int) $payment->party_id, 'unapplied', -$left);
            }
        }

        // the name the student has today: the party keeps the one of the first posting
        $names = DB::table('accounting_parties as p')->leftJoin('acc_student_parties as l', 'l.accounting_party_id', '=', 'p.id')->leftJoin('students as s', 's.id', '=', 'l.student_id')
            ->whereIn('p.id', array_keys($parties))->get(['p.id', 'p.code', 'p.name', 's.first_name', 's.last_name'])
            ->each(fn (object $p) => $p->name = trim($p->first_name.' '.$p->last_name) ?: $p->name)->keyBy('id');
        $totals = array_fill_keys([...$buckets, 'total'], 0);
        $rows = [];

        foreach ($parties as $partyId => $row) {
            $row['total'] = array_sum($row);
            if (array_sum(array_map('abs', $row)) === 0) {
                continue;
            }
            foreach ($row as $k => $v) {
                $totals[$k] += $v;
            }
            $rows[] = ['code' => $names[$partyId]->code ?? '', 'student' => $names[$partyId]->name ?? '', ...array_map(fn (int $c) => Money::fromCents($c), $row)];
        }

        usort($rows, fn ($a, $b) => [Money::toCents($b['total']), $a['code']] <=> [Money::toCents($a['total']), $b['code']]);

        return ['columns' => ['code', 'student', ...$buckets, 'total'], 'rows' => $rows, 'totals' => array_map(fn (int $c) => Money::fromCents($c), $totals), 'as_of' => true];
    }

    /** Ledger branch of an IMS branch inside the current company (for callers that hold a scope already). */
    protected function ledgerBranch(string $imsCompanyId, string $imsBranchId): LedgerBranch
    {
        return $this->ensureBranch($imsCompanyId, $imsBranchId);
    }

    /** Category => account for the simple forms. @return array{in: array<string, string>, out: array<string, string>} */
    public function categories(string $imsCompanyId): array
    {
        return $this->inCompany($imsCompanyId, fn () => [
            'in' => collect(ChartMap::MONEY_IN)->map(fn ($role) => $this->roleAccount($role)->account_code.' '.$this->roleAccount($role)->account_name)->all(),
            'out' => collect(ChartMap::MONEY_OUT)->map(fn ($role) => $this->roleAccount($role)->account_code.' '.$this->roleAccount($role)->account_name)->all(),
        ]);
    }
}
