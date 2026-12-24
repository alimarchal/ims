<?php

namespace App\Services\Payroll;

use Illuminate\Support\Facades\DB;

/** Advances / loans: what payroll already recovered (posted or paid runs, optionally ignoring one draft run). */
final class AdvanceLedger
{
    public static function recoveredCents(string $companyId, string $advanceId, ?string $exceptRunId = null): int
    {
        return Paisa::of(DB::table('payroll_run_items as it')
            ->join('payroll_run_lines as l', 'l.id', '=', 'it.line_id')
            ->join('payroll_runs as r', 'r.id', '=', 'l.run_id')
            ->where('it.company_id', $companyId)->where('it.advance_id', $advanceId)->where('r.status', '<>', 'draft')
            ->when($exceptRunId, fn ($q) => $q->where('r.id', '<>', $exceptRunId))
            ->sum('it.amount'));
    }

    /** Recovered paisa of many advances in one query. @param list<string> $advanceIds @return array<string, int> */
    public static function recoveredMap(string $companyId, array $advanceIds): array
    {
        return DB::table('payroll_run_items as it')
            ->join('payroll_run_lines as l', 'l.id', '=', 'it.line_id')
            ->join('payroll_runs as r', 'r.id', '=', 'l.run_id')
            ->where('it.company_id', $companyId)->whereIn('it.advance_id', $advanceIds)->where('r.status', '<>', 'draft')
            ->groupBy('it.advance_id')->selectRaw('it.advance_id, sum(it.amount) as total')
            ->pluck('total', 'advance_id')->map(fn ($v) => Paisa::of($v))->all();
    }

    /** @return array{amount: int, recovered: int, outstanding: int} */
    public static function state(string $companyId, object $advance): array
    {
        $recovered = self::recoveredCents($companyId, (string) $advance->id);

        return ['amount' => Paisa::of($advance->amount), 'recovered' => $recovered, 'outstanding' => Paisa::of($advance->amount) - $recovered];
    }
}
