<?php

namespace App\Services\Reporting;

use App\Models\User;
use App\Services\Accounting\AccountingBridge;
use App\Services\Accounting\AccountingScope;
use App\Services\Dashboard\DashboardScope;
use App\Services\Reports\Definitions\CollectionEfficiencyReport;
use App\Services\Reports\ReportRunner;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

/**
 * Owner's one-page business view for a period: profit (income statement), money position (cash + bank books), where the money
 * goes (expense breakdown), 6-month trend, branch comparison (head office), receivables ageing and fee collection.
 *
 * Every ledger figure comes from the owner's chart-of-accounts package through AccountingBridge::report() only; the fee figures from
 * the IMS report registry. Nothing here posts or caches.
 */
final class BusinessSummary
{
    public const PRESETS = ['month', 'last_month', 'quarter', 'fiscal_year', 'custom'];

    public string $from;

    public string $to;

    public string $preset;

    public function __construct(private readonly User $user, public readonly AccountingScope $scope, array $input, private readonly AccountingBridge $books)
    {
        $ds = DashboardScope::forUser($user);
        $today = $ds->today;
        $fy = $ds->fiscalStartMonth ?: 7;
        $this->preset = in_array($input['preset'] ?? null, self::PRESETS, true) ? $input['preset'] : 'month';
        [$from, $to] = match ($this->preset) {
            'last_month' => [$today->subMonthNoOverflow()->startOfMonth(), $today->subMonthNoOverflow()->endOfMonth()],
            'quarter' => [$today->firstOfQuarter(), $today],
            'fiscal_year' => [CarbonImmutable::create($today->month >= $fy ? $today->year : $today->year - 1, $fy, 1), $today],
            'custom' => [self::date($input['from'] ?? null) ?? $today->startOfMonth(), self::date($input['to'] ?? null) ?? $today],
            default => [$today->startOfMonth(), $today],
        };
        if ($from->greaterThan($to)) {
            [$from, $to] = [$to, $from];
        }
        $this->from = $from->toDateString();
        $this->to = $to->toDateString();
    }

    /** @return array<string, mixed> */
    public function build(): array
    {
        $is = $this->books->report($this->scope, 'income-statement', ['from' => $this->from, 'to' => $this->to]);
        $cash = $this->books->report($this->scope, 'cash-book', ['from' => $this->from, 'to' => $this->to])['totals'] ?? [];
        $bank = $this->books->report($this->scope, 'bank-book', ['from' => $this->from, 'to' => $this->to])['totals'] ?? [];
        $ageing = $this->books->report($this->scope, 'receivables', ['to' => $this->to])['totals'] ?? [];
        $income = (float) ($is['totals']['income'] ?? 0);
        $expense = (float) ($is['totals']['expense'] ?? 0);

        return [
            'period' => ['from' => $this->from, 'to' => $this->to, 'preset' => $this->preset],
            'profit' => ['income' => self::m($income), 'expense' => self::m($expense), 'net' => self::m($income - $expense),
                'margin' => $income > 0 ? round(100 * ($income - $expense) / $income, 1) : null],
            'money' => ['cash' => $cash['closing'] ?? '0.00', 'bank' => $bank['closing'] ?? '0.00',
                'cash_in' => self::m((float) ($cash['debit'] ?? 0) + (float) ($bank['debit'] ?? 0)), 'cash_out' => self::m((float) ($cash['credit'] ?? 0) + (float) ($bank['credit'] ?? 0))],
            'expenses' => self::breakdown(array_values(array_filter($is['rows'] ?? [], fn ($r) => $r['section'] === 'expense')), $expense),
            'income' => self::breakdown(array_values(array_filter($is['rows'] ?? [], fn ($r) => $r['section'] === 'income')), $income),
            'trend' => $this->trend(),
            'branches' => $this->branches(),
            'ageing' => $ageing,
            'fees' => $this->fees(),
        ];
    }

    /** Last 6 months up to the period end: income, expense, net. @return list<array<string, mixed>> */
    private function trend(): array
    {
        $end = CarbonImmutable::parse($this->to);
        $out = [];
        for ($i = 5; $i >= 0; $i--) {
            $m = $end->subMonthsNoOverflow($i);
            $is = $this->books->report($this->scope, 'income-statement', ['from' => $m->startOfMonth()->toDateString(), 'to' => ($i === 0 ? $end : $m->endOfMonth())->toDateString()]);
            $inc = (float) ($is['totals']['income'] ?? 0);
            $exp = (float) ($is['totals']['expense'] ?? 0);
            $out[] = ['month' => $m->format('Y-m'), 'income' => self::m($inc), 'expense' => self::m($exp), 'net' => self::m($inc - $exp)];
        }

        return $out;
    }

    /** Head office (consolidated): one row per branch. @return list<array<string, mixed>> */
    private function branches(): array
    {
        if (! $this->scope->consolidated || count($this->scope->branchIds) < 2) {
            return [];
        }
        $names = DB::table('branches')->where('company_id', $this->scope->companyId)->whereIn('id', $this->scope->branchIds)->pluck('name', 'id');

        return collect($this->scope->branchIds)->map(function (string $id) use ($names) {
            $is = $this->books->report(AccountingScope::forUser($this->user, $id), 'income-statement', ['from' => $this->from, 'to' => $this->to]);
            $inc = (float) ($is['totals']['income'] ?? 0);
            $exp = (float) ($is['totals']['expense'] ?? 0);

            return ['id' => $id, 'name' => $names[$id] ?? '?', 'income' => self::m($inc), 'expense' => self::m($exp), 'net' => self::m($inc - $exp),
                'margin' => $inc > 0 ? round(100 * ($inc - $exp) / $inc, 1) : null];
        })->sortByDesc(fn ($r) => (float) $r['net'])->values()->all();
    }

    /** Fees due in the period vs collected on them (registry report, same branch scope). @return array<string, mixed> */
    private function fees(): array
    {
        $runner = new ReportRunner(new CollectionEfficiencyReport);
        $filters = ['from' => $this->from, 'to' => $this->to, 'by' => 'branch'] + ($this->scope->single() ? ['branch' => $this->scope->single()] : []);
        $t = $runner->totals($runner->context($this->user, $filters));
        $billed = (float) ($t['billed'] ?? 0);

        return ['billed' => self::m($billed), 'collected' => self::m((float) ($t['collected'] ?? 0)), 'outstanding' => self::m((float) ($t['outstanding'] ?? 0)),
            'overdue' => self::m((float) ($t['overdue'] ?? 0)), 'efficiency' => $billed > 0 ? round(100 * (float) ($t['collected'] ?? 0) / $billed, 1) : null];
    }

    /** Top 7 accounts + "Other". @param list<array<string, mixed>> $rows @return list<array<string, mixed>> */
    private static function breakdown(array $rows, float $total): array
    {
        usort($rows, fn ($a, $b) => (float) $b['amount'] <=> (float) $a['amount']);
        $rows = array_values(array_filter($rows, fn ($r) => (float) $r['amount'] != 0.0));
        $top = array_slice($rows, 0, 7);
        $rest = array_sum(array_map(fn ($r) => (float) $r['amount'], array_slice($rows, 7)));
        $out = array_map(fn ($r) => ['code' => $r['code'], 'account' => $r['account'], 'amount' => self::m((float) $r['amount']),
            'share' => $total > 0 ? round(100 * (float) $r['amount'] / $total, 1) : 0], $top);
        if ($rest != 0.0) {
            $out[] = ['code' => '', 'account' => __('Other'), 'amount' => self::m($rest), 'share' => $total > 0 ? round(100 * $rest / $total, 1) : 0];
        }

        return $out;
    }

    private static function m(float $v): string
    {
        return number_format($v, 2, '.', '');
    }

    private static function date(mixed $v): ?CarbonImmutable
    {
        return is_string($v) && preg_match('/^\d{4}-\d{2}-\d{2}$/', $v) === 1 && checkdate((int) substr($v, 5, 2), (int) substr($v, 8, 2), (int) substr($v, 0, 4))
            ? CarbonImmutable::parse($v) : null;
    }
}
