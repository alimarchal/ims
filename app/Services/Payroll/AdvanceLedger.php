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

    /** @return array{amount: int, recovered: int, outstanding: int} */
    public static function state(string $companyId, object $advance): array
    {
        $recovered = self::recoveredCents($companyId, (string) $advance->id);

        return ['amount' => Paisa::of($advance->amount), 'recovered' => $recovered, 'outstanding' => Paisa::of($advance->amount) - $recovered];
    }
}
