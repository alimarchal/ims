<?php

namespace App\Services\Payroll;

use Illuminate\Database\Query\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Fee share of teachers for one branch and window, as DELTAS against what posted runs already paid (payroll_share_basis.counted):
 *
 *  basis "collected": every payment allocation of an invoice of the branch (payment posted, received up to the window end, and
 *    received or allocated inside the window) is spread over the invoice's lines in proportion to their amounts (largest remainder,
 *    exact paisa); the part that lands on a share-eligible line (fee kind, e.g. tuition, with a course run) goes to the run's
 *    teachers by weight (payroll_item_weights, default equal). The percent is the teacher's fee-share rule active on the PAYMENT
 *    date (a mid-month rate change therefore splits a month by payment date).
 *  basis "invoiced": the same with issued invoice lines (issue date) instead of payments.
 *
 *  Corrections: an allocation that disappeared (invoice voided -> money became credit / refund) or whose payment was voided, and
 *  an invoice line that was voided or repriced, produce a negative delta = CLAWBACK of the share paid earlier.
 */
final class ShareCalculator
{
    private ?bool $hasLinksView = null;

    /**
     * @param  list<string>  $feeKinds
     * @return list<array<string, mixed>> basis rows (cents and hundredths as ints), keyed by profile_id inside each row
     */
    public function compute(string $companyId, string $branchId, string $from, string $to, string $mode, array $feeKinds, callable $rules, bool $catchLate = true): array
    {
        return $mode === 'invoiced'
            ? $this->invoiced($companyId, $branchId, $from, $to, $feeKinds, $rules)
            : $this->collected($companyId, $branchId, $from, $to, $feeKinds, $rules, $catchLate);
    }

    /** @param list<string> $feeKinds */
    private function collected(string $companyId, string $branchId, string $from, string $to, array $feeKinds, callable $rules, bool $catchLate = true): array
    {
        $fresh = DB::table('payment_allocations as pa')
            ->join('payments as p', 'p.id', '=', 'pa.payment_id')
            ->join('invoices as i', 'i.id', '=', 'pa.invoice_id')
            ->where('pa.company_id', $companyId)->where('i.company_id', $companyId)->where('i.branch_id', $branchId)
            ->where('p.status', 'posted')->where('i.status', '<>', 'void')
            ->where('p.received_on', '<=', $to)
            ->where(fn ($q) => $catchLate ? $q->where('p.received_on', '>=', $from)->orWhere('pa.created_at', '>=', $from.' 00:00:00') : $q->where('p.received_on', '>=', $from))
            ->whereExists(fn ($q) => $q->selectRaw('1')->from('invoice_lines as il')->join('fee_types as ft', 'ft.id', '=', 'il.fee_type_id')
                ->whereColumn('il.invoice_id', 'i.id')->whereNotNull('il.enrollment_item_id')->whereIn('ft.kind', $feeKinds))
            ->get(['pa.id as allocation_id', 'pa.amount', 'pa.invoice_id', 'p.id as payment_id', 'p.received_on', 'i.student_id', 'i.total']);

        $lines = $this->eligibleLines($companyId, $fresh->pluck('invoice_id')->unique()->values()->all(), $feeKinds);
        $desired = [];
        $meta = [];

        foreach ($fresh as $a) {
            $invoiceLines = $lines->get($a->invoice_id, collect());
            $parts = $this->spread(Paisa::of($a->amount), Paisa::of($a->total), $invoiceLines);

            foreach ($invoiceLines as $line) {
                if (! $line->eligible || ($parts[$line->id] ?? 0) === 0) {
                    continue;
                }
                foreach ($this->teacherParts($companyId, $line, $parts[$line->id]) as $profileId => [$cents, $weightShare]) {
                    $key = 'a:'.$a->allocation_id.':'.$line->id.':'.$profileId;
                    $desired[$key] = $cents;
                    $meta[$key] = ['profile_id' => $profileId, 'source' => 'allocation', 'allocation_id' => $a->allocation_id, 'invoice_line_id' => $line->id,
                        'invoice_id' => $a->invoice_id, 'payment_id' => $a->payment_id, 'student_id' => $a->student_id, 'course_id' => $line->course_id,
                        'program_id' => $line->program_id, 'basis_on' => $a->received_on, 'weight_share' => $weightShare];
                }
            }
        }

        // counted money whose allocation is gone (invoice voided) or whose payment was voided: desired 0
        $gone = DB::table('payroll_share_basis as b')
            ->leftJoin('payment_allocations as pa', 'pa.id', '=', 'b.allocation_id')
            ->leftJoin('payments as p', 'p.id', '=', 'b.payment_id')
            ->where('b.company_id', $companyId)->where('b.branch_id', $branchId)->where('b.counted', true)->where('b.source', 'allocation')
            ->where(fn ($q) => $q->whereNull('pa.id')->orWhere('p.status', 'void'))
            ->groupBy('b.source_key')->havingRaw('SUM(b.fee_amount) <> 0')
            ->selectRaw('b.source_key')->pluck('source_key')->all();

        return $this->deltas($companyId, $branchId, $desired, $meta, $gone, $rules, $to);
    }

    /** @param list<string> $feeKinds */
    private function invoiced(string $companyId, string $branchId, string $from, string $to, array $feeKinds, callable $rules): array
    {
        $rows = DB::table('invoice_lines as il')
            ->join('invoices as i', 'i.id', '=', 'il.invoice_id')
            ->join('fee_types as ft', 'ft.id', '=', 'il.fee_type_id')
            ->join('enrollment_items as ei', 'ei.id', '=', 'il.enrollment_item_id')
            ->join('enrollments as e', 'e.id', '=', 'ei.enrollment_id')
            ->where('il.company_id', $companyId)->where('i.company_id', $companyId)->where('i.branch_id', $branchId)
            ->whereNotIn('i.status', ['scheduled', 'void'])->whereIn('ft.kind', $feeKinds)
            ->where('i.issue_date', '<=', $to)
            ->where(fn ($q) => $q->where('i.issue_date', '>=', $from)->orWhere('il.updated_at', '>=', $from.' 00:00:00'))
            ->get(['il.id', 'il.amount', 'il.invoice_id', 'il.enrollment_item_id', 'ei.course_id', 'e.program_id', 'i.student_id', 'i.issue_date']);

        $desired = [];
        $meta = [];

        foreach ($rows as $line) {
            $line->eligible = true;
            foreach ($this->teacherParts($companyId, $line, Paisa::of($line->amount)) as $profileId => [$cents, $weightShare]) {
                $key = 'i:'.$line->id.':'.$profileId;
                $desired[$key] = $cents;
                $meta[$key] = ['profile_id' => $profileId, 'source' => 'invoice', 'allocation_id' => null, 'invoice_line_id' => $line->id,
                    'invoice_id' => $line->invoice_id, 'payment_id' => null, 'student_id' => $line->student_id, 'course_id' => $line->course_id,
                    'program_id' => $line->program_id, 'basis_on' => $line->issue_date, 'weight_share' => $weightShare];
            }
        }

        $gone = DB::table('payroll_share_basis as b')
            ->leftJoin('invoice_lines as il', 'il.id', '=', 'b.invoice_line_id')
            ->leftJoin('invoices as i', 'i.id', '=', 'il.invoice_id')
            ->where('b.company_id', $companyId)->where('b.branch_id', $branchId)->where('b.counted', true)->where('b.source', 'invoice')
            ->where(fn ($q) => $q->whereNull('il.id')->orWhere('i.status', 'void'))
            ->groupBy('b.source_key')->havingRaw('SUM(b.fee_amount) <> 0')
            ->selectRaw('b.source_key')->pluck('source_key')->all();

        return $this->deltas($companyId, $branchId, $desired, $meta, $gone, $rules, $to);
    }

    /**
     * desired - counted per key. $rules($profileId, $branchId, $courseId, $programId, $date) -> ?array{0: string rule_id, 1: int pct}.
     *
     * @param  array<string, int>  $desired
     * @param  array<string, array<string, mixed>>  $meta
     * @param  list<string>  $gone
     * @return list<array<string, mixed>>
     */
    private function deltas(string $companyId, string $branchId, array $desired, array $meta, array $gone, callable $rules, string $to): array
    {
        $keys = array_values(array_unique(array_merge(array_keys($desired), $gone)));
        $counted = [];

        foreach (array_chunk($keys, 1000) as $chunk) {
            $rows = DB::table('payroll_share_basis')->where('company_id', $companyId)->where('branch_id', $branchId)->where('counted', true)
                ->whereIn('source_key', $chunk)->orderBy('created_at')->get();
            foreach ($rows as $r) {
                $c = &$counted[$r->source_key];
                $c['fee'] = ($c['fee'] ?? 0) + Paisa::of($r->fee_amount);
                $c['share'] = ($c['share'] ?? 0) + Paisa::of($r->share_amount);
                $c['row'] = $r;
                unset($c);
            }
        }

        $out = [];

        foreach ($keys as $key) {
            $want = $desired[$key] ?? 0;
            $had = $counted[$key]['fee'] ?? 0;
            $delta = $want - $had;

            if ($delta === 0) {
                continue;
            }

            if ($want === 0 || $delta < 0) {
                // clawback (all or part) at the percent that was paid
                $prev = $counted[$key]['row'] ?? null;
                if ($prev === null) {
                    continue;
                }
                $share = $want === 0 ? -($counted[$key]['share'] ?? 0) : Paisa::percentOf($delta, Paisa::pct($prev->percent));
                $out[] = ['source_key' => $key, 'fee' => $delta, 'percent' => Paisa::pct($prev->percent), 'share' => $share, 'rule_id' => $prev->rule_id,
                    'profile_id' => $prev->profile_id, 'source' => $prev->source, 'allocation_id' => $prev->allocation_id, 'invoice_line_id' => $prev->invoice_line_id,
                    'invoice_id' => $prev->invoice_id, 'payment_id' => $prev->payment_id, 'student_id' => $prev->student_id, 'course_id' => $prev->course_id,
                    'program_id' => $prev->program_id, 'basis_on' => min($to, now()->toDateString()), 'weight_share' => $prev->weight_share];

                continue;
            }

            $m = $meta[$key];
            $rule = $rules($m['profile_id'], $branchId, $m['course_id'], $m['program_id'], $m['basis_on']);
            if ($rule === null || $rule[1] === 0) {
                continue;
            }
            $out[] = ['source_key' => $key, 'fee' => $delta, 'percent' => $rule[1], 'share' => Paisa::percentOf($delta, $rule[1]), 'rule_id' => $rule[0]] + $m;
        }

        return $out;
    }

    /**
     * Lines of the invoices with their course run, course, programme and eligibility. @param list<string> $invoiceIds
     *
     * @param  list<string>  $feeKinds
     * @return Collection<string, Collection<int, object>>
     */
    private function eligibleLines(string $companyId, array $invoiceIds, array $feeKinds): Collection
    {
        if ($invoiceIds === []) {
            return collect();
        }

        return DB::table('invoice_lines as il')
            ->join('fee_types as ft', 'ft.id', '=', 'il.fee_type_id')
            ->leftJoin('enrollment_items as ei', 'ei.id', '=', 'il.enrollment_item_id')
            ->leftJoin('enrollments as e', 'e.id', '=', 'ei.enrollment_id')
            ->where('il.company_id', $companyId)->whereIn('il.invoice_id', $invoiceIds)
            ->orderBy('il.sort')->orderBy('il.id')
            ->get(['il.id', 'il.invoice_id', 'il.amount', 'il.enrollment_item_id', 'ft.kind', 'ei.course_id', 'e.program_id'])
            ->each(function ($l) use ($feeKinds): void {
                // (a block closure: an arrow fn returning false would stop each() early)
                $l->eligible = $l->enrollment_item_id !== null && in_array($l->kind, $feeKinds, true);
            })
            ->groupBy('invoice_id');
    }

    /**
     * Spread an allocation over the invoice's lines by line amount (any part of the total not on a line, e.g. a header fine, keeps its share).
     *
     * @param  Collection<int, object>  $lines
     * @return array<string, int> line id => cents
     */
    private function spread(int $allocation, int $total, Collection $lines): array
    {
        $weights = [];
        foreach ($lines as $l) {
            $weights[$l->id] = max(0, Paisa::of($l->amount));
        }
        $rest = $total - array_sum($weights);
        if ($rest > 0) {
            $weights['_rest'] = $rest;
        }
        if (array_sum($weights) <= 0) {
            return [];
        }
        $parts = Paisa::split(min($allocation, array_sum($weights)), $weights);
        unset($parts['_rest']);

        return $parts;
    }

    /**
     * Teachers of the line's course run with a payroll profile: profile id => [cents, weight share "0.5000"]. Teachers without a
     * profile still take their weight (their part is simply not paid by payroll).
     *
     * @return array<string, array{0: int, 1: string}>
     */
    private function teacherParts(string $companyId, object $line, int $cents): array
    {
        $teachers = $this->teachersOf($companyId, (string) $line->enrollment_item_id);
        if ($teachers === []) {
            return [];
        }
        $weights = array_map(fn (array $t) => $t['weight'], $teachers);
        $total = array_sum($weights);
        if ($total <= 0) {
            return [];
        }
        $parts = Paisa::split($cents, $weights);
        $out = [];
        foreach ($teachers as $userId => $t) {
            if ($t['profile'] === null || $t['weight'] <= 0 || $parts[$userId] === 0) {
                continue;
            }
            $out[$t['profile']] = [$parts[$userId], number_format(intdiv($t['weight'] * 10000 * 2 + $total, 2 * $total) / 10000, 4, '.', '')];
        }

        return $out;
    }

    /** @var array<string, array<int, array{weight: int, profile: ?string}>> */
    private array $teacherCache = [];

    /** @var array<int, ?string> user id => profile id */
    private array $profileByUser = [];

    /** @return array<int, array{weight: int, profile: ?string}> user id => weight + profile */
    public function teachersOf(string $companyId, string $itemId): array
    {
        if (isset($this->teacherCache[$itemId])) {
            return $this->teacherCache[$itemId];
        }

        $ids = $this->linkQuery($companyId)->where('l.enrollment_item_id', $itemId)->pluck('l.teacher_id')->map(fn ($id) => (int) $id)->unique()->values()->all();
        $weights = DB::table('payroll_item_weights')->where('company_id', $companyId)->where('enrollment_item_id', $itemId)->pluck('weight', 'teacher_id');
        $missing = array_values(array_filter($ids, fn ($id) => ! array_key_exists($id, $this->profileByUser)));
        if ($missing !== []) {
            $found = DB::table('payroll_profiles')->where('company_id', $companyId)->whereIn('user_id', $missing)->where('is_active', true)->pluck('id', 'user_id');
            foreach ($missing as $id) {
                $this->profileByUser[$id] = $found[$id] ?? null;
            }
        }

        $out = [];
        foreach ($ids as $id) {
            $out[$id] = ['weight' => (int) ($weights[$id] ?? 1), 'profile' => $this->profileByUser[$id]];
        }

        return $this->teacherCache[$itemId] = $out;
    }

    /** Every (course run, teacher) pair: the academics view when present (lead + co-teachers), else the lead only. */
    public function linkQuery(string $companyId): Builder
    {
        $this->hasLinksView ??= DB::selectOne("SELECT to_regclass('enrollment_item_teacher_links') IS NOT NULL AS ok")->ok;

        if ($this->hasLinksView) {
            return DB::table('enrollment_item_teacher_links as l')->where('l.company_id', $companyId);
        }

        return DB::query()->fromSub(DB::table('enrollment_items as ei')->join('enrollments as e', 'e.id', '=', 'ei.enrollment_id')->where('ei.company_id', $companyId)
            ->whereRaw('coalesce(ei.teacher_id, e.teacher_id) IS NOT NULL')
            ->selectRaw('ei.company_id, ei.id AS enrollment_item_id, coalesce(ei.teacher_id, e.teacher_id) AS teacher_id'), 'l')->where('l.company_id', $companyId);
    }
}
