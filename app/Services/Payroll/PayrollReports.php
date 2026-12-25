<?php

namespace App\Services\Payroll;

use App\Support\Database\Sql;
use Illuminate\Support\Facades\DB;

/**
 * Payroll reports over APPROVED payrolls (posted / paid) of the given branches and months. Every query is filtered by company and
 * by the caller's visible branches (branch isolation).
 */
final class PayrollReports
{
    public const REPORTS = ['teachers', 'months', 'share', 'deductions', 'balances'];

    /**
     * @param  list<string>  $branchIds
     * @return array{columns: list<array{key: string, label: string, money?: bool}>, rows: list<array<string, mixed>>, totals: array<string, string>}
     */
    public function build(string $report, string $companyId, array $branchIds, string $from, string $to): array
    {
        $runs = fn () => DB::table('payroll_runs as r')->where('r.company_id', $companyId)->whereIn('r.branch_id', $branchIds)
            ->whereIn('r.status', ['posted', 'paid'])->whereBetween('r.period', [$from, $to]);

        [$columns, $rows] = match ($report) {
            'months' => $this->months($runs()),
            'share' => $this->share($runs()),
            'deductions' => $this->deductions($runs()),
            'balances' => $this->balances($companyId, $branchIds),
            default => $this->teachers($runs()),
        };

        $totals = [];
        foreach ($columns as $c) {
            if (! empty($c['money'])) {
                $totals[$c['key']] = Paisa::money(array_sum(array_map(fn ($r) => Paisa::of($r[$c['key']] ?? 0), $rows)));
            }
        }

        return ['columns' => $columns, 'rows' => $rows, 'totals' => $totals];
    }

    private function teachers($q): array
    {
        $rows = $q->join('payroll_run_lines as l', 'l.run_id', '=', 'r.id')
            ->leftJoin(DB::raw("(SELECT line_id,
                    SUM(CASE WHEN kind = 'base' THEN amount END) AS base,
                    COALESCE(SUM(CASE WHEN kind = 'share' THEN amount END), 0) - COALESCE(SUM(CASE WHEN kind = 'clawback' THEN amount END), 0) AS share,
                    SUM(CASE WHEN kind IN ('per_class', 'per_hour', 'per_student') THEN amount END) AS classes
                FROM payroll_run_items GROUP BY line_id) AS k"), 'k.line_id', '=', 'l.id')
            ->groupBy('l.profile_id')
            ->selectRaw('MAX(l.name) AS name, COUNT(*) AS months, COALESCE(SUM(k.base), 0) AS base, COALESCE(SUM(k.share), 0) AS share, COALESCE(SUM(k.classes), 0) AS classes,
                SUM(l.earnings) AS earnings, SUM(l.deductions) AS deductions, SUM(l.retention) AS retention, SUM(l.recovery) AS recovery, SUM(GREATEST(l.net, 0)) AS net,
                COALESCE(SUM(CASE WHEN l.paid_on IS NOT NULL THEN l.net END), 0) AS paid')
            ->orderBy('name')->get();

        return [[
            ['key' => 'name', 'label' => 'Name'], ['key' => 'months', 'label' => 'Payslips'], ['key' => 'base', 'label' => 'Basic', 'money' => true],
            ['key' => 'share', 'label' => 'Fee share', 'money' => true], ['key' => 'classes', 'label' => 'Class pay', 'money' => true],
            ['key' => 'earnings', 'label' => 'Earnings', 'money' => true], ['key' => 'deductions', 'label' => 'Deductions', 'money' => true],
            ['key' => 'retention', 'label' => 'Security held', 'money' => true], ['key' => 'recovery', 'label' => 'Advance recovered', 'money' => true],
            ['key' => 'net', 'label' => 'Net', 'money' => true], ['key' => 'paid', 'label' => 'Paid', 'money' => true],
        ], $rows->map(fn ($r) => (array) $r)->all()];
    }

    private function months($q): array
    {
        $rows = $q->join('branches as b', 'b.id', '=', 'r.branch_id')->leftJoin('payroll_run_lines as l', 'l.run_id', '=', 'r.id')
            ->groupBy('r.id', 'r.period', 'r.number', 'b.name')
            ->selectRaw(Sql::yearMonth('r.period').' AS month, r.number, b.name AS branch, COUNT(l.id) AS people, COALESCE(SUM(l.earnings), 0) AS earnings,
                COALESCE(SUM(l.deductions), 0) AS deductions, COALESCE(SUM(l.retention), 0) AS retention, COALESCE(SUM(l.recovery), 0) AS recovery,
                COALESCE(SUM(GREATEST(l.net, 0)), 0) AS net, COALESCE(SUM(CASE WHEN l.paid_on IS NOT NULL THEN l.net END), 0) AS paid')
            ->orderBy('r.period')->orderBy('b.name')->get();

        return [[
            ['key' => 'month', 'label' => 'Month'], ['key' => 'number', 'label' => 'Payroll'], ['key' => 'branch', 'label' => 'Branch'], ['key' => 'people', 'label' => 'People'],
            ['key' => 'earnings', 'label' => 'Earnings', 'money' => true], ['key' => 'deductions', 'label' => 'Deductions', 'money' => true],
            ['key' => 'retention', 'label' => 'Security held', 'money' => true], ['key' => 'recovery', 'label' => 'Advance recovered', 'money' => true],
            ['key' => 'net', 'label' => 'Net', 'money' => true], ['key' => 'paid', 'label' => 'Paid', 'money' => true],
        ], $rows->map(fn ($r) => (array) $r)->all()];
    }

    private function share($q): array
    {
        $rows = $q->join('payroll_share_basis as s', fn ($j) => $j->on('s.run_id', '=', 'r.id')->where('s.left_out', false))->join('payroll_profiles as p', 'p.id', '=', 's.profile_id')
            ->leftJoin('courses as c', 'c.id', '=', 's.course_id')
            ->groupBy('s.profile_id', 's.course_id')
            ->selectRaw("MAX(p.name) AS name, COALESCE(MAX(c.name), '-') AS course, COUNT(DISTINCT s.student_id) AS students,
                SUM(s.fee_amount) AS fees, SUM(s.share_amount) AS share,
                CASE WHEN SUM(s.fee_amount) <> 0 THEN ROUND(SUM(s.share_amount) * 100 / SUM(s.fee_amount), 2) ELSE 0 END AS rate,
                COALESCE(SUM(CASE WHEN s.share_amount < 0 THEN s.share_amount END), 0) AS clawed")
            ->orderBy('name')->orderBy('course')->get();

        return [[
            ['key' => 'name', 'label' => 'Teacher'], ['key' => 'course', 'label' => 'Course'], ['key' => 'students', 'label' => 'Students'],
            ['key' => 'fees', 'label' => 'Fees collected (teacher part)', 'money' => true], ['key' => 'rate', 'label' => 'Share %'],
            ['key' => 'share', 'label' => 'Share paid', 'money' => true], ['key' => 'clawed', 'label' => 'Of which returned', 'money' => true],
        ], $rows->map(fn ($r) => (array) $r)->all()];
    }

    private function deductions($q): array
    {
        $rows = $q->join('payroll_run_lines as l', 'l.run_id', '=', 'r.id')->join('payroll_run_items as i', 'i.line_id', '=', 'l.id')
            ->whereIn('i.kind', ['absence', 'fine', 'deduction', 'clawback', 'advance', 'retention'])
            ->groupBy('l.profile_id')
            ->selectRaw("MAX(l.name) AS name,
                COALESCE(SUM(CASE WHEN i.kind = 'absence' THEN i.amount END), 0) AS absence, COUNT(CASE WHEN i.kind = 'absence' THEN 1 END) AS days,
                COALESCE(SUM(CASE WHEN i.kind = 'fine' THEN i.amount END), 0) AS fine, COALESCE(SUM(CASE WHEN i.kind = 'deduction' THEN i.amount END), 0) AS deduction,
                COALESCE(SUM(CASE WHEN i.kind = 'clawback' THEN i.amount END), 0) AS clawback, COALESCE(SUM(CASE WHEN i.kind = 'advance' THEN i.amount END), 0) AS advance,
                COALESCE(SUM(CASE WHEN i.kind = 'retention' THEN i.amount END), 0) AS retention, SUM(i.amount) AS total")
            ->orderBy('name')->get();

        return [[
            ['key' => 'name', 'label' => 'Name'], ['key' => 'days', 'label' => 'Absences'], ['key' => 'absence', 'label' => 'Absence cuts', 'money' => true],
            ['key' => 'fine', 'label' => 'Fines', 'money' => true], ['key' => 'deduction', 'label' => 'Other deductions', 'money' => true],
            ['key' => 'clawback', 'label' => 'Share returned', 'money' => true], ['key' => 'advance', 'label' => 'Advance recovered', 'money' => true],
            ['key' => 'retention', 'label' => 'Security held', 'money' => true], ['key' => 'total', 'label' => 'Total', 'money' => true],
        ], $rows->map(fn ($r) => (array) $r)->all()];
    }

    /** @param list<string> $branchIds */
    private function balances(string $companyId, array $branchIds): array
    {
        $adv = DB::table('payroll_advances as a')->where('a.company_id', $companyId)->whereIn('a.branch_id', $branchIds)->where('a.status', '<>', 'void')
            ->leftJoin(DB::raw("(SELECT it.advance_id, SUM(it.amount) AS rec FROM payroll_run_items it JOIN payroll_run_lines l ON l.id = it.line_id
                JOIN payroll_runs r ON r.id = l.run_id WHERE it.advance_id IS NOT NULL AND r.status <> 'draft' GROUP BY it.advance_id) AS x"), 'x.advance_id', '=', 'a.id')
            ->groupBy('a.profile_id')->selectRaw('a.profile_id, SUM(a.amount) AS given, COALESCE(SUM(x.rec), 0) AS recovered')->get()->keyBy('profile_id');
        $sec = DB::table('payroll_security_entries')->where('company_id', $companyId)->whereIn('branch_id', $branchIds)->groupBy('profile_id')
            ->selectRaw("profile_id, SUM(CASE WHEN kind = 'retain' THEN amount END) AS retained, COALESCE(SUM(CASE WHEN kind <> 'retain' THEN amount END), 0) AS returned")
            ->get()->keyBy('profile_id');
        $ids = $adv->keys()->merge($sec->keys())->unique();
        $names = DB::table('payroll_profiles')->where('company_id', $companyId)->whereIn('id', $ids)->pluck('name', 'id');
        $rows = $ids->map(fn ($id) => [
            'name' => $names[$id] ?? '-',
            'given' => (string) ($adv[$id]->given ?? '0'), 'recovered' => (string) ($adv[$id]->recovered ?? '0'),
            'outstanding' => Paisa::money(Paisa::of($adv[$id]->given ?? 0) - Paisa::of($adv[$id]->recovered ?? 0)),
            'retained' => (string) ($sec[$id]->retained ?? '0'), 'returned' => (string) ($sec[$id]->returned ?? '0'),
            'held' => Paisa::money(Paisa::of($sec[$id]->retained ?? 0) - Paisa::of($sec[$id]->returned ?? 0)),
        ])->sortBy('name')->values()->all();

        return [[
            ['key' => 'name', 'label' => 'Name'], ['key' => 'given', 'label' => 'Advances given', 'money' => true], ['key' => 'recovered', 'label' => 'Recovered', 'money' => true],
            ['key' => 'outstanding', 'label' => 'Outstanding', 'money' => true], ['key' => 'retained', 'label' => 'Security held (total)', 'money' => true],
            ['key' => 'returned', 'label' => 'Released / refunded', 'money' => true], ['key' => 'held', 'label' => 'Security balance', 'money' => true],
        ], $rows];
    }
}
