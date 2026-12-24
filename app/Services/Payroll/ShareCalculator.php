<?php

namespace App\Services\Payroll;

use Illuminate\Database\Query\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Fee share of teachers for one branch and window, as DELTAS against what posted runs already paid (payroll_share_basis.counted).
 * A "piece" is one amount of fee money: a payment allocation on an invoice line (key a:<allocation>:<line>) or a billed line (i:<line>).
 *
 *  basis "collected": every payment allocation of an invoice of the branch (payment posted, received up to the window end, and not seen by
 *    an earlier payroll) is spread over the invoice's lines in proportion to their amounts (largest remainder, exact paisa); the part that
 *    lands on a share-eligible line (fee kind, e.g. tuition, with a course run) goes to the run's teachers by weight
 *    (payroll_item_weights, default equal). The percent is the teacher's fee-share rule active on the PAYMENT date.
 *  basis "completed": the same payments, but each line counts on the later of the day the money came in and the day its course run
 *    ends (the planned end; for a dropped / transferred student the day of leaving). A frozen (paused) run waits. Marks never matter.
 *  basis "invoiced": the same with issued invoice lines (issue date) instead of payments; bills older than the branch's first payroll
 *    keep counting by receipt.
 *
 *  Seen: a payroll sees what was in the system when it was worked out. Whatever was entered later for its month (a fee received after an
 *  early approval, a receipt entered late) is caught by the next payroll. The first payroll of a branch starts clean from its own month.
 *
 *  Once and only once (settle()): the money of a piece that was shared stays with whoever got it. A new teacher, another split or another
 *  basis only shares what is left of the piece, and of the bill line. When the piece itself gets smaller (cancelled receipt or bill,
 *  reduced bill), the difference is taken back from the people who were paid for it = CLAWBACK.
 *
 *  A line counted as billed, looked at by receipts again: together they count for the larger of what the bill covered and the money received
 *  so far, never both. Receipts below the billed part add nothing; what was added above it goes back when a receipt is cancelled (aboveReceived()).
 */
final class ShareCalculator
{
    /** SQL: the day a course run is over (ei = enrollment_items, e = enrollments); NULL while it is paused. */
    private const FINISH = "CASE WHEN ei.status = 'paused' THEN NULL
        WHEN ei.status = 'skipped' OR e.status IN ('dropped', 'transferred') THEN LEAST(ei.ends_on, COALESCE(e.status_changed_at::date, ei.ends_on))
        ELSE ei.ends_on END";

    private ?bool $hasLinksView = null;

    /** @var array<string, list<array{profile: string, enrollment: ?string}>> student id => people with a share of that student */
    private array $picks = [];

    private string $companyId = '';

    private string $branchId = '';

    /** First day of the window, moved back to the day an earlier payroll of an unfinished month was worked out. */
    private string $open = '';

    /** Moment the previous payroll was worked out: it saw everything entered before; null = first payroll of the branch. */
    private ?string $since = null;

    /** @var Collection<int, object> earlier payrolls of the branch: starts_on, share_from, ends_on, basis, computed_at */
    private Collection $earlier;

    /** @var list<array{profile: ?string, item: string, fee: int}> new fee money of teachers nobody pays a share to (see settle()) */
    private array $unshared = [];

    /**
     * @param  list<string>  $feeKinds
     * @param  array<string, list<array{profile: string, enrollment: ?string}>>  $picks  RuleBook::picks(): people who get a share of
     *                                                                                   particular students, also when they do not teach them
     * @param  ?Collection<int, object>  $earlier  the branch's earlier payrolls, oldest first (none = this is the first)
     * @return list<array<string, mixed>> basis rows (cents and hundredths as ints), keyed by profile_id inside each row
     */
    public function compute(string $companyId, string $branchId, string $from, string $to, string $mode, array $feeKinds, callable $rules, array $picks = [], ?Collection $earlier = null): array
    {
        [$this->companyId, $this->branchId, $this->picks, $this->unshared] = [$companyId, $branchId, $picks, []];
        $this->earlier = $earlier ?? collect();
        [$this->open, $this->since] = [$from, null];
        if ($this->earlier->isNotEmpty()) {
            $this->since = (string) ($this->earlier->last()->computed_at ?? $from.' 00:00:00');
            $this->open = min($from, substr($this->since, 0, 10));
        }

        $gone = $this->gone();
        $pieces = match ($mode) {
            'invoiced' => $this->invoiced($to, $feeKinds, $gone),
            'completed' => $this->completed($to, $feeKinds),
            default => $this->collected($to, $feeKinds),
        };
        if ($this->since !== null) {
            // fees left out of an earlier payroll come first: they are offered again until they are paid
            $pieces = $this->leftOut($to, $feeKinds) + $pieces;
        }

        return $this->settle($pieces, $gone, $mode === 'invoiced' ? [] : $this->reducedBills(), $mode === 'invoiced' ? [] : $this->countedBothWays(), $rules, $to);
    }

    /** New fee money that nobody gets a share of, per teacher (profile null = no pay record). @return list<array{profile: ?string, item: string, fee: int}> */
    public function unshared(): array
    {
        return $this->unshared;
    }

    /** First day of the earlier payrolls of some bases, null = none. @param list<string> $bases */
    private function first(array $bases = []): ?string
    {
        return $this->earlier->when($bases !== [], fn ($c) => $c->whereIn('basis', $bases))->min('share_from');
    }

    /** Sub-query: an earlier payroll of the branch whose month holds $day but that was worked out before $touched. @param list<string> $bases */
    private function missedRun(Builder $q, string $day, string $touched, array $bases): Builder
    {
        return $q->selectRaw('1')->from('payroll_runs as mr')->where('mr.company_id', $this->companyId)->where('mr.branch_id', $this->branchId)
            ->whereNull('mr.only_profile_id')->where('mr.starts_on', '<=', $this->earlier->last()->starts_on)->whereIn('mr.basis', $bases)
            ->whereRaw("{$day} BETWEEN mr.share_from AND mr.ends_on")->whereRaw("{$touched} >= mr.computed_at");
    }

    /** Money received since the first payroll on a bill older than it: a "billed" payroll does not see it as a bill. */
    private function onOldBills(Builder $q, string $receivedSince): Builder
    {
        return $q->where('p.received_on', '>=', $receivedSince)->where('i.issue_date', '<', $this->first());
    }

    /**
     * Money that counts by the day it was received (money allocated or added to an allocation later counts then).
     *
     * @param  list<string>  $feeKinds
     * @return array<string, array<string, mixed>>
     */
    private function collected(string $to, array $feeKinds): array
    {
        $waiting = $this->first(['completed']);     // money of courses that were still running
        $billed = $this->first(['invoiced']);
        $rows = $this->allocations($to, $feeKinds)
            ->where(fn ($q) => $q->where('p.received_on', '>=', $this->open)
                ->when($this->since !== null, fn ($w) => $w->orWhere('pa.updated_at', '>=', $this->since)
                    ->orWhereExists(fn ($x) => $this->missedRun($x, 'p.received_on', 'pa.updated_at', ['collected'])))
                ->when($waiting !== null, fn ($w) => $w->orWhere('p.received_on', '>=', $waiting)
                    ->orWhereExists(fn ($x) => $this->eligibleRun($x, $feeKinds)->whereRaw(self::FINISH.' >= ?', [$waiting])))
                ->when($billed !== null, fn ($w) => $w->orWhere(fn ($x) => $this->onOldBills($x, $billed))))
            ->get(self::ALLOCATION_COLUMNS);

        return $this->pieces($rows, $feeKinds, fn (object $a) => $a->received_on);
    }

    /**
     * Money that counts by the later of received and course finished.
     *
     * @param  list<string>  $feeKinds
     * @return array<string, array<string, mixed>>
     */
    private function completed(string $to, array $feeKinds): array
    {
        $first = $this->first();
        $billed = $this->first(['invoiced']);
        $rows = $this->allocations($to, $feeKinds)
            ->where(fn ($q) => $q->where('p.received_on', '>=', $this->open)
                ->orWhereExists(fn ($x) => $this->eligibleRun($x, $feeKinds)->where(fn ($w) => $w->whereRaw(self::FINISH.' BETWEEN ? AND ?', [$this->open, $to])
                    ->when($this->since !== null, fn ($l) => $l->orWhere('ei.updated_at', '>=', $this->since)->orWhere('e.updated_at', '>=', $this->since))))
                ->when($this->since !== null, fn ($w) => $w->orWhere('pa.updated_at', '>=', $this->since)
                    ->orWhereExists(fn ($x) => $this->missedRun($x, 'GREATEST(p.received_on, mr.share_from)', 'pa.updated_at', ['completed'])))
                ->when($billed !== null, fn ($w) => $w->orWhere(fn ($x) => $this->onOldBills($x, $billed))))
            ->get(self::ALLOCATION_COLUMNS);

        return $this->pieces($rows, $feeKinds, function (object $a, object $line) use ($to, $first, $billed): ?string {
            if ($line->finish_on === null || $line->finish_on > $to) {
                return null;   // still running (or frozen): the money waits
            }
            $on = max($a->received_on, $line->finish_on);
            if ($on >= $this->open || ($this->since !== null && $a->changed_on >= $this->since)) {
                return $on;
            }
            if ($first === null || $on < $first) {
                return null;
            }

            // the course was closed earlier than planned, or the money entered, after that month's payroll was worked out
            return $line->touched_on >= $this->since || ($billed !== null && $on >= $billed && $a->issue_date < $first)
                || $this->earlier->contains(fn (object $r) => $r->basis === 'completed' && $on >= $r->share_from && $on <= $r->ends_on && $r->computed_at !== null && $a->changed_on >= $r->computed_at)
                ? $on : null;
        });
    }

    private const ALLOCATION_COLUMNS = ['pa.id as allocation_id', 'pa.amount', 'pa.invoice_id', 'pa.updated_at as changed_on', 'p.id as payment_id', 'p.received_on',
        'i.student_id', 'i.total', 'i.issue_date'];

    /** Posted money received up to $to on live invoices of the branch that have a share-eligible line. @param list<string> $feeKinds */
    private function allocations(string $to, array $feeKinds): Builder
    {
        return DB::table('payment_allocations as pa')
            ->join('payments as p', 'p.id', '=', 'pa.payment_id')
            ->join('invoices as i', 'i.id', '=', 'pa.invoice_id')
            ->where('pa.company_id', $this->companyId)->where('i.company_id', $this->companyId)->where('i.branch_id', $this->branchId)
            ->where('p.status', 'posted')->where('i.status', '<>', 'void')
            ->where('p.received_on', '<=', $to)
            ->whereExists(fn ($q) => $this->eligibleRun($q, $feeKinds))
            ->orderBy('p.received_on')->orderBy('pa.id');
    }

    /** Sub-query: a share-eligible line of invoice i with its course run. @param list<string> $feeKinds */
    private function eligibleRun(Builder $q, array $feeKinds): Builder
    {
        return $q->selectRaw('1')->from('invoice_lines as il')->join('fee_types as ft', 'ft.id', '=', 'il.fee_type_id')
            ->join('enrollment_items as ei', 'ei.id', '=', 'il.enrollment_item_id')->join('enrollments as e', 'e.id', '=', 'ei.enrollment_id')
            ->whereColumn('il.invoice_id', 'i.id')->whereIn('ft.kind', $feeKinds);
    }

    /**
     * The part of every allocation on every eligible line. $when(allocation, line) -> null (not now) or the day it counts.
     *
     * @param  Collection<int, object>  $allocations
     * @param  list<string>  $feeKinds
     * @return array<string, array<string, mixed>>
     */
    private function pieces(Collection $allocations, array $feeKinds, callable $when): array
    {
        $lines = $this->eligibleLines($this->companyId, $allocations->pluck('invoice_id')->unique()->values()->all(), $feeKinds);
        $out = [];

        foreach ($allocations as $a) {
            $invoiceLines = $lines->get($a->invoice_id, collect());
            $parts = $this->spread(Paisa::of($a->amount), Paisa::of($a->total), $invoiceLines);

            foreach ($invoiceLines as $line) {
                if (! $line->eligible || ($parts[$line->id] ?? 0) === 0 || ($on = $when($a, $line)) === null) {
                    continue;
                }
                $out['a:'.$a->allocation_id.':'.$line->id] = $this->piece($line, $parts[$line->id], $on, ['source' => 'allocation', 'allocation_id' => $a->allocation_id,
                    'payment_id' => $a->payment_id, 'invoice_id' => $a->invoice_id, 'student_id' => $a->student_id]);
            }
        }

        return $out;
    }

    /** @param array<string, mixed> $meta @return array<string, mixed> money = its amount, full = the whole line, meta = columns of the basis rows */
    private function piece(object $line, int $cents, string $on, array $meta): array
    {
        return ['line' => $line, 'money' => $cents, 'full' => Paisa::of($line->amount), 'on' => $on, 'waiting' => [],
            'meta' => $meta + ['invoice_line_id' => $line->id, 'course_id' => $line->course_id, 'program_id' => $line->program_id]];
    }

    /**
     * Issued invoice lines not seen yet, lines changed since, and lines whose counted receipt was cancelled (the bill still stands).
     * After a change of basis: also the bills of the earlier payrolls, and receipts on bills older than the first payroll.
     *
     * @param  list<string>  $feeKinds
     * @param  array<string, string>  $gone
     * @return array<string, array<string, mixed>>
     */
    private function invoiced(string $to, array $feeKinds, array $gone): array
    {
        $switched = $this->first(['collected', 'completed']);
        $rows = $this->billedLines($to, $feeKinds)
            ->where(fn ($q) => $q->where('i.issue_date', '>=', min($this->open, $switched ?? $this->open))->orWhere('il.updated_at', '>=', $this->since ?? $this->open.' 00:00:00')
                ->when($gone !== [], fn ($w) => $w->orWhereIn('il.id', array_values(array_unique($gone))))
                ->when($this->since !== null, fn ($w) => $w->orWhereExists(fn ($x) => $this->missedRun($x, 'i.issue_date', 'GREATEST(il.updated_at, i.issue_date::timestamptz)', ['invoiced']))))
            ->when($switched !== null, fn ($q) => $q->where('i.issue_date', '>=', $this->first()))
            ->get(self::LINE_COLUMNS);
        $old = $switched === null ? [] : $this->pieces(
            $this->allocations($to, $feeKinds)->where(fn ($q) => $this->onOldBills($q, $this->first()))->get(self::ALLOCATION_COLUMNS), $feeKinds, fn (object $a) => $a->received_on);

        return $this->billed($rows) + $old;
    }

    private const LINE_COLUMNS = ['il.id', 'il.amount', 'il.invoice_id', 'il.enrollment_item_id', 'il.updated_at as changed_on', 'ei.course_id', 'ei.enrollment_id',
        'e.program_id', 'i.student_id', 'i.issue_date'];

    /** Share-eligible lines of the branch's invoices issued up to $to. @param list<string> $feeKinds */
    private function billedLines(string $to, array $feeKinds): Builder
    {
        return DB::table('invoice_lines as il')
            ->join('invoices as i', 'i.id', '=', 'il.invoice_id')
            ->join('fee_types as ft', 'ft.id', '=', 'il.fee_type_id')
            ->join('enrollment_items as ei', 'ei.id', '=', 'il.enrollment_item_id')
            ->join('enrollments as e', 'e.id', '=', 'ei.enrollment_id')
            ->where('il.company_id', $this->companyId)->where('i.company_id', $this->companyId)->where('i.branch_id', $this->branchId)
            ->whereNotIn('i.status', ['scheduled', 'void'])->whereIn('ft.kind', $feeKinds)
            ->where('i.issue_date', '<=', $to);
    }

    /** @param Collection<int, object> $rows @return array<string, array<string, mixed>> */
    private function billed(Collection $rows): array
    {
        return $rows->mapWithKeys(fn (object $line) => ['i:'.$line->id => $this->piece($line, Paisa::of($line->amount), $line->issue_date, [
            'source' => 'invoice', 'allocation_id' => null, 'payment_id' => null, 'invoice_id' => $line->invoice_id, 'student_id' => $line->student_id])])->all();
    }

    /**
     * Fees left out of an earlier payroll and not paid since, worked out afresh (a cancelled receipt simply drops out). If the class has
     * another teacher now, the waiting money goes with the class, unless that teacher had no share on the day the fee counts: then it is
     * still the original teacher's (settle()).
     *
     * @param  list<string>  $feeKinds
     * @return array<string, array<string, mixed>>
     */
    private function leftOut(string $to, array $feeKinds): array
    {
        $rows = DB::table('payroll_share_basis as b')->join('payroll_runs as r', 'r.id', '=', 'b.run_id')->leftJoin('payroll_rules as pr', 'pr.id', '=', 'b.rule_id')
            ->where('b.company_id', $this->companyId)->where('b.branch_id', $this->branchId)->where('b.left_out', true)->where('r.starts_on', '<=', $this->earlier->last()->starts_on)
            ->whereNotExists(fn ($q) => $q->selectRaw('1')->from('payroll_share_basis as c')->join('payroll_runs as cr', 'cr.id', '=', 'c.run_id')
                ->whereColumn('c.company_id', 'b.company_id')->whereColumn('c.branch_id', 'b.branch_id')->whereColumn('c.source_key', 'b.source_key')
                ->where('c.counted', true)->where(fn ($w) => $w->whereColumn('cr.starts_on', '>', 'r.starts_on')
                ->orWhere(fn ($o) => $o->whereNotNull('r.only_profile_id')->whereNull('cr.only_profile_id')->whereColumn('cr.ends_on', '>=', 'r.starts_on'))))
            ->orderBy('r.starts_on')
            ->get(['b.source', 'b.source_key', 'b.profile_id', 'b.allocation_id', 'b.invoice_line_id', 'b.basis_on', 'b.fee_amount', 'b.weight_share', 'pr.student_id as picked']);
        if ($rows->isEmpty()) {
            return [];
        }
        $money = $rows->where('source', 'allocation');
        $bills = $rows->where('source', 'invoice');
        $found = ($money->isEmpty() ? [] : $this->pieces(
            $this->allocations($to, $feeKinds)->whereIn('pa.id', $money->pluck('allocation_id')->unique()->values())->get(self::ALLOCATION_COLUMNS), $feeKinds, fn (object $a) => $a->received_on))
            + ($bills->isEmpty() ? [] : $this->billed($this->billedLines($to, $feeKinds)->whereIn('il.id', $bills->pluck('invoice_line_id')->unique()->values())->get(self::LINE_COLUMNS)));

        $out = [];
        foreach ($rows as $r) {
            $key = self::pieceOf($r);
            if (isset($found[$key])) {
                $out[$key] ??= $found[$key];
                $out[$key]['waiting'][$r->profile_id] = ['on' => $r->basis_on, 'fee' => Paisa::of($r->fee_amount), 'weight' => $r->weight_share,
                    'outside' => $r->picked !== null && (float) $r->weight_share >= 1];
            }
        }

        return $out;
    }

    /** A source_key without its teacher = the piece of money. */
    private static function pieceOf(object $row): string
    {
        return substr($row->source_key, 0, -strlen(':'.$row->profile_id));
    }

    /**
     * Counted pieces that are no longer true, whatever the basis is today: the allocation is gone (invoice voided), the payment was
     * voided, or the billed line / invoice was voided.
     *
     * @return array<string, string> source key => invoice line
     */
    private function gone(): array
    {
        $counted = fn (string $source) => DB::table('payroll_share_basis as b')->where('b.company_id', $this->companyId)->where('b.branch_id', $this->branchId)
            ->where('b.counted', true)->where('b.source', $source)->groupBy('b.source_key', 'b.invoice_line_id')->havingRaw('SUM(b.fee_amount) <> 0')->select('b.source_key', 'b.invoice_line_id');

        return array_merge(
            $counted('allocation')->leftJoin('payment_allocations as pa', 'pa.id', '=', 'b.allocation_id')->leftJoin('payments as p', 'p.id', '=', 'b.payment_id')
                ->where(fn ($q) => $q->whereNull('pa.id')->orWhere('p.status', 'void'))->pluck('invoice_line_id', 'source_key')->all(),
            $counted('invoice')->leftJoin('invoice_lines as il', 'il.id', '=', 'b.invoice_line_id')->leftJoin('invoices as i', 'i.id', '=', 'il.invoice_id')
                ->where(fn ($q) => $q->whereNull('il.id')->orWhere('i.status', 'void'))->pluck('invoice_line_id', 'source_key')->all(),
        );
    }

    /** Lines changed since the last payroll that were counted as billed, for payrolls that no longer look at bills. @return array<string, int> line id => amount now */
    private function reducedBills(): array
    {
        if ($this->since === null || $this->first(['invoiced']) === null) {
            return [];
        }

        return DB::table('invoice_lines as il')->join('invoices as i', 'i.id', '=', 'il.invoice_id')->where('il.company_id', $this->companyId)->where('i.branch_id', $this->branchId)
            ->where('i.status', '<>', 'void')->where('il.updated_at', '>=', $this->since)
            ->whereExists(fn ($q) => $q->selectRaw('1')->from('payroll_share_basis as b')->whereColumn('b.company_id', 'il.company_id')->whereColumn('b.invoice_line_id', 'il.id')
                ->where('b.counted', true)->where('b.source', 'invoice'))
            ->pluck('il.amount', 'il.id')->map(fn ($v) => Paisa::of($v))->all();
    }

    /** Lines counted as billed and by receipts. @return list<string> */
    private function countedBothWays(): array
    {
        if ($this->since === null || $this->first(['invoiced']) === null) {
            return [];
        }

        return DB::table('payroll_share_basis')->where('company_id', $this->companyId)->where('branch_id', $this->branchId)->where('counted', true)
            ->whereNotNull('invoice_line_id')->groupBy('invoice_line_id')->havingRaw('COUNT(DISTINCT source) > 1')->pluck('invoice_line_id')->all();
    }

    /** Posted money received up to $to, per line (the same spreading as the pieces). @param list<string> $lineIds @return array<string, int> line id => paisa */
    private function receivedOn(array $lineIds, string $to): array
    {
        $out = [];
        foreach (array_chunk($lineIds, 1000) as $chunk) {
            $invoices = DB::table('invoice_lines')->where('company_id', $this->companyId)->whereIn('id', $chunk)->distinct()->pluck('invoice_id')->all();
            $lines = $this->eligibleLines($this->companyId, $invoices, []);
            $money = DB::table('payment_allocations as pa')->join('payments as p', 'p.id', '=', 'pa.payment_id')->join('invoices as i', 'i.id', '=', 'pa.invoice_id')
                ->where('pa.company_id', $this->companyId)->whereIn('pa.invoice_id', $invoices)->where('p.status', 'posted')->where('i.status', '<>', 'void')
                ->where('p.received_on', '<=', $to)->get(['pa.invoice_id', 'pa.amount', 'i.total']);
            foreach ($money as $a) {
                foreach ($this->spread(Paisa::of($a->amount), Paisa::of($a->total), $lines->get($a->invoice_id, collect())) as $line => $cents) {
                    $out[$line] = ($out[$line] ?? 0) + $cents;
                }
            }
        }

        return $out;
    }

    /** @var array<string, int> line id => money received up to the piece being settled, for lines also counted as billed */
    private array $received = [];

    /** @var array<string, array<string, true>> line id => receipts left out of a payroll before the line was counted as billed: still due beside the bill */
    private array $beforeBill = [];

    /** @var array<string, array<string, array<string, mixed>>> line id => source key => what approved payrolls counted (fee, share, rows; late = part of the fee added by receipts after the line was counted as billed), kept up to date by settle() */
    private array $books = [];

    /**
     * What approved payrolls counted on these lines. A row is "outside" when it was a share of this very student for somebody who did not
     * teach the class: the whole fee again, beside the teachers' own money.
     *
     * @param  list<string>  $lineIds
     */
    private function loadBooks(array $lineIds): void
    {
        [$this->books, $this->beforeBill] = [[], []];
        $maybe = [];     // piece => key => row: whole fee by a student rule: the only teacher of the class, or somebody outside
        $sure = [];      // piece => true: a teacher of the class was counted (or left out) by an ordinary rule or a part
        foreach (array_chunk($lineIds, 1000) as $chunk) {
            $rows = DB::table('payroll_share_basis as b')->leftJoin('payroll_rules as pr', 'pr.id', '=', 'b.rule_id')
                ->join('payroll_runs as br', 'br.id', '=', 'b.run_id')->leftJoin('invoice_lines as bl', 'bl.id', '=', 'b.invoice_line_id')
                ->where('b.company_id', $this->companyId)->where('b.branch_id', $this->branchId)->whereIn('b.invoice_line_id', $chunk)
                ->where(fn ($q) => $q->where('b.counted', true)->orWhere(fn ($w) => $w->where('b.left_out', true)
                    ->whereExists(fn ($x) => $x->selectRaw('1')->from('payroll_runs as r')->whereColumn('r.id', 'b.run_id')->where('r.status', '<>', 'draft'))))
                ->orderBy('b.created_at')->orderBy('b.id')->get(['b.*', 'pr.student_id as picked', 'br.basis', 'bl.enrollment_item_id as item']);
            foreach ($rows as $r) {
                $piece = self::pieceOf($r);
                if ($r->picked !== null && (float) $r->weight_share >= 1) {
                    $maybe[$piece][$r->source_key] = $r;
                } else {
                    $sure[$piece] = true;
                }
                if (! $r->counted) {
                    continue;
                }
                $b = &$this->books[$r->invoice_line_id][$r->source_key];
                $b ??= ['piece' => $piece, 'profile' => $r->profile_id, 'source' => $r->source, 'fee' => 0, 'late' => 0, 'share' => 0, 'percents' => [], 'outside' => false];
                if (abs(Paisa::of($r->share_amount) - Paisa::percentOf(Paisa::of($r->fee_amount), Paisa::pct($r->percent))) > 1) {
                    $b['percents']['hand'] = $b['percents']['less'] = true;     // paid less than the percent (payslip by hand, days absent): given back in proportion
                }
                $b['fee'] += Paisa::of($r->fee_amount);
                $b['share'] += Paisa::of($r->share_amount);
                $b['percents'][$r->percent] = true;
                $b['row'] = $r;
                unset($b);
            }
            $this->noteLate($rows);
        }
        foreach ($maybe as $piece => $rows) {
            // the whole fee goes to one teacher at most: of several people it is the one who teaches the class, all others are outside
            $rows = collect($rows);
            $own = isset($sure[$piece]) ? null : ($rows->count() === 1 ? $rows->first() : ($rows->first(fn (object $r) => $r->item !== null
                && in_array($r->profile_id, array_column($this->teachersOf($this->companyId, $r->item), 'profile'), true)) ?? $rows->first()));
            foreach ($rows as $key => $r) {
                if ($r !== $own && isset($this->books[$r->invoice_line_id][$key])) {
                    $this->books[$r->invoice_line_id][$key]['outside'] = true;
                }
            }
        }
    }

    /**
     * Which receipts were counted after the line was counted as billed. Within one payroll the bill comes last when fees counted as billed
     * (it took what the receipts had left), and first otherwise (a bill left out earlier).
     *
     * @param  Collection<int, object>  $rows
     */
    private function noteLate(Collection $rows): void
    {
        $seen = [];
        foreach ($rows->groupBy('run_id') as $run) {
            foreach ($run->sortBy(fn (object $r) => ($r->source === 'invoice') === ($r->basis === 'invoiced') ? 1 : 0) as $r) {
                $line = $r->invoice_line_id;
                if ($r->source === 'invoice') {
                    if ($r->basis === 'invoiced' && Paisa::of($r->fee_amount) > 0) {
                        $this->beforeBill[$line] = ($this->beforeBill[$line] ?? []) + ($seen[$line] ?? []);
                        foreach ($this->books[$line] ?? [] as $key => $b) {
                            $this->books[$line][$key]['late'] = 0;
                        }
                    }
                } elseif (! $r->counted) {
                    $seen[$line][self::pieceOf($r)] = true;
                } elseif (! isset($this->beforeBill[$line][self::pieceOf($r)])) {
                    $late = &$this->books[$line][$r->source_key]['late'];
                    $late = max(0, $late + Paisa::of($r->fee_amount));
                    unset($late);
                }
            }
        }
    }

    /** Fee counted so far on a line. @return array<string, int> source key => paisa */
    private function held(string $line, ?string $piece = null, ?string $profile = null, bool $class = false): array
    {
        return array_map(fn (array $b) => $b['fee'], array_filter($this->books[$line] ?? [], fn (array $b) => $b['fee'] !== 0
            && ($piece === null || $b['piece'] === $piece) && ($profile === null || $b['profile'] === $profile) && (! $class || ! $b['outside'])));
    }

    /** Take $cut paisa of fee back from one counted key, at the percent that was paid. @return array<string, mixed> */
    private function takeBack(string $line, string $key, int $cut, string $to): array
    {
        $b = &$this->books[$line][$key];
        $prev = $b['row'];
        $share = $cut === $b['fee'] ? -$b['share'] : (count($b['percents']) === 1 ? Paisa::percentOf(-$cut, Paisa::pct($prev->percent)) : -intdiv($b['share'] * $cut, max(1, $b['fee'])));
        $b['fee'] -= $cut;
        $b['late'] = max(0, $b['late'] - $cut);
        $b['share'] += $share;

        return ['source_key' => $key, 'fee' => -$cut, 'percent' => Paisa::pct($prev->percent), 'share' => $share, 'rule_id' => $prev->rule_id,
            'profile_id' => $prev->profile_id, 'source' => $prev->source, 'allocation_id' => $prev->allocation_id, 'invoice_line_id' => $prev->invoice_line_id,
            'invoice_id' => $prev->invoice_id, 'payment_id' => $prev->payment_id, 'student_id' => $prev->student_id, 'course_id' => $prev->course_id,
            'program_id' => $prev->program_id, 'basis_on' => min($to, now()->toDateString()), 'weight_share' => $prev->weight_share];
    }

    /** Take money back from the people who were paid for it: from each in proportion, newest first. @param array<string, int> $held @return list<array<string, mixed>> */
    private function takeBackFrom(string $line, array $held, int $cut, string $to): array
    {
        $by = [];
        foreach ($held as $key => $fee) {
            $by[$this->books[$line][$key]['profile']][$key] = $fee;
        }
        $out = [];
        foreach (Paisa::split(min($cut, array_sum($held)), array_map(array_sum(...), $by)) as $profile => $part) {
            foreach (array_reverse($by[$profile], true) as $key => $fee) {
                if (($take = min($part, $fee)) > 0) {
                    $out[] = $this->takeBack($line, $key, $take, $to);
                    $part -= $take;
                }
            }
        }

        return $out;
    }

    /**
     * Desired minus counted. $rules(profile, branch, course, program, date, student, enrolment, outside) -> ?array{0: string rule_id, 1: int pct}.
     *
     * @param  array<string, array<string, mixed>>  $pieces
     * @param  array<string, string>  $gone
     * @param  array<string, int>  $reduced
     * @param  list<string>  $bothWays
     * @return list<array<string, mixed>>
     */
    private function settle(array $pieces, array $gone, array $reduced, array $bothWays, callable $rules, string $to): array
    {
        foreach (array_chunk(array_values(array_unique(array_map(fn (array $p) => (string) $p['line']->enrollment_item_id, $pieces))), 1000) as $items) {
            $this->loadTeachers($this->companyId, $items);
        }
        $this->loadBooks(array_values(array_unique([...array_map(fn (array $p) => $p['line']->id, array_values($pieces)), ...array_values($gone), ...array_keys($reduced), ...$bothWays])));
        $receipts = array_filter($pieces, fn (array $p) => $p['meta']['source'] === 'allocation');
        $bills = array_column(array_column(array_filter($pieces, fn (array $p) => $p['meta']['source'] === 'invoice'), 'line'), 'id', 'id');
        $mixed = array_filter(array_unique(array_map(fn (array $p) => $p['line']->id, array_values($receipts))),
            fn (string $l) => isset($bills[$l]) || in_array('invoice', array_column($this->books[$l] ?? [], 'source'), true));
        $this->received = array_fill_keys($mixed, 0);
        foreach ($this->receivedOn(array_values(array_unique([...$mixed, ...$bothWays])), $to) as $l => $cents) {
            $this->received[$l] = $cents;
        }
        $out = [];

        foreach ($gone as $key => $line) {
            if (($fee = $this->books[$line][$key]['fee'] ?? 0) !== 0) {
                $out[] = $this->takeBack($line, $key, $fee, $to);
            }
        }

        // receipts of one bill are looked at one after the other: each sees the money received up to it
        $ahead = [];
        foreach ($receipts as $key => $p) {
            $ahead[$key] = max(0, $p['money'] - array_sum($this->held($p['line']->id, $key, class: true)));
            $this->received[$p['line']->id] = ($this->received[$p['line']->id] ?? 0) - $ahead[$key];
        }
        foreach ($pieces as $key => $p) {
            if (isset($ahead[$key])) {
                $this->received[$p['line']->id] += $ahead[$key];
            }
            array_push($out, ...$this->settlePiece($key, $p, $rules, $to));
        }

        foreach ($reduced as $line => $amount) {
            $held = $this->held($line, class: true);
            if (($cut = array_sum($held) - $amount) > 0) {
                array_push($out, ...$this->takeBackFrom($line, $held, $cut, $to));
            }
            array_push($out, ...$this->outsidersAbove($line, null, $amount, $to));
        }

        foreach ($bothWays as $line) {
            array_push($out, ...$this->aboveReceived($line, $to));
        }

        return $out;
    }

    /**
     * A receipt that added nothing (the bill covered it) was cancelled: what later receipts added is only kept as far as the money received
     * still goes beyond the billed part. The class together, and everybody outside it alone. @return list<array<string, mixed>>
     */
    private function aboveReceived(string $line, string $to): array
    {
        $groups = [];
        foreach ($this->books[$line] ?? [] as $key => $b) {
            $groups[$b['outside'] ? $b['profile'] : ''][$key] = $b;
        }
        $out = [];
        foreach ($groups as $books) {
            $late = array_filter(array_map(fn (array $b) => min($b['late'], $b['fee']), $books), fn (int $v) => $v > 0);
            $fee = array_sum(array_column($books, 'fee'));
            $cut = $fee - max($fee - array_sum($late), $this->received[$line] ?? 0);
            if ($late !== [] && $cut > 0) {
                array_push($out, ...$this->takeBackFrom($line, $late, $cut, $to));
            }
        }

        return $out;
    }

    /** People outside the class who were paid for more than the fee is now. @return list<array<string, mixed>> */
    private function outsidersAbove(string $line, ?string $piece, int $money, string $to): array
    {
        $out = [];
        foreach (array_unique(array_column(array_filter($this->books[$line] ?? [], fn (array $b) => $b['outside']), 'profile')) as $profile) {
            $held = array_filter($this->held($line, $piece, $profile), fn (string $k) => $this->books[$line][$k]['outside'], ARRAY_FILTER_USE_KEY);
            if (($cut = array_sum($held) - $money) > 0) {
                array_push($out, ...$this->takeBackFrom($line, $held, $cut, $to));
            }
        }

        return $out;
    }

    /** @param array<string, mixed> $p @return list<array<string, mixed>> */
    private function settlePiece(string $key, array $p, callable $rules, string $to): array
    {
        $line = $p['line'];
        $bill = $p['meta']['source'] === 'invoice';
        $scope = $bill ? null : $key;               // a bill is the whole line, whatever way its money was counted
        $class = $this->held($line->id, $scope, class: true);
        $shared = array_sum($class);
        $out = $this->outsidersAbove($line->id, $scope, $p['money'], $to);

        if ($shared > $p['money']) {
            return [...$out, ...$this->takeBackFrom($line->id, $class, $shared - $p['money'], $to)];
        }

        $parts = $this->teacherParts($this->companyId, $line, $p['money']);
        // the line was also counted as a bill: receipts only add the money received beyond what the bill covered
        $asBill = ! $bill && array_filter($this->held($line->id, class: true), fn (string $k) => $this->books[$line->id][$k]['source'] === 'invoice', ARRAY_FILTER_USE_KEY) !== [];
        $cap = $asBill && ! isset($this->beforeBill[$line->id][$key]) ? min($p['full'], max($this->billedPart($line->id), $this->received[$line->id] ?? 0)) : $p['full'];
        $full = $asBill ? $this->teacherParts($this->companyId, $line, $cap) : $parts;
        $firstWait = $p['waiting'] === [] ? null : reset($p['waiting'])['on'];
        $rule = fn (string $who, string $on, bool $outside) => (($r = $rules($who, $this->branchId, $line->course_id, $line->program_id, $on, $p['meta']['student_id'], $line->enrollment_id, $outside)) === null || $r[1] === 0 ? null : $r);

        $want = [];                                  // profile => [paisa, rule, day, weight]
        $kept = $p['money'];                         // parts of teachers without a share (and without a pay record) stay with the institute
        $keptFull = $cap;
        $fresh = $shared === 0 && $p['waiting'] === [] && $p['on'] >= $this->open;
        $had = [];
        foreach ($parts as $who => [$cents, $weight, $outside]) {
            $had[$who] = array_sum($this->held($line->id, $scope, $who));
            $hadLine = $asBill ? array_sum($this->held($line->id, null, $who)) : 0;
            $on = $p['waiting'][$who]['on'] ?? $firstWait ?? $p['on'];
            $r = $rule($who, $on, $outside);
            $more = max(0, $asBill ? min($cents - $had[$who], ($full[$who][0] ?? 0) - $hadLine) : $cents - $had[$who]);
            if ($outside) {
                if ($r !== null && $more > 0 && ($firstWait === null || $had[$who] > 0 || isset($p['waiting'][$who]))) {
                    $out[] = $this->give($key, $p, $who, $more, $r, $on, $weight, true);
                }

                continue;
            }
            $kept -= $cents;
            $keptFull -= $full[$who][0] ?? 0;
            if ($r === null) {
                $kept += max(0, $cents - $had[$who]);
                $keptFull += max(0, ($full[$who][0] ?? 0) - $hadLine);
                if ($fresh) {
                    $this->unshared[] = ['profile' => $who, 'item' => (string) $line->enrollment_item_id, 'fee' => $cents];
                }
            } elseif ($more > 0) {
                $want[$who] = [$more, $r, $on, $weight];
            }
        }
        $nobody = $p['money'] - array_sum(array_map(fn (array $x) => $x[2] ? 0 : $x[0], $parts));
        if ($fresh && $nobody > 0) {
            $this->unshared[] = ['profile' => null, 'item' => (string) $line->enrollment_item_id, 'fee' => $nobody];
        }

        // only what nobody got yet can be shared: the piece, and the line when it was also counted as a bill
        $left = $p['money'] - $shared;
        $lineLeft = $asBill ? $cap - array_sum($this->held($line->id, class: true)) : PHP_INT_MAX;
        $budget = max(0, min($left - $kept, $asBill ? $lineLeft - $keptFull : PHP_INT_MAX));
        $sum = array_sum(array_column($want, 0));
        $given = min($sum, $budget);
        if ($given > 0) {
            foreach ($given === $sum ? array_map(fn (array $w) => $w[0], $want) : Paisa::split($given, array_map(fn (array $w) => $w[0], $want)) as $who => $cents) {
                if ($cents > 0) {
                    $out[] = $this->give($key, $p, $who, $cents, $want[$who][1], $want[$who][2],
                        $given === $sum ? $want[$who][3] : self::weight($had[$who] + $cents, $p['money']));
                }
            }
        }

        // a fee left out for a teacher who gave up the class, and nobody there now is entitled to it: it is still theirs
        $rest = min($left, $lineLeft) - $given;
        foreach ($p['waiting'] as $who => $w) {
            if ($rest <= 0 || $w['outside'] || isset($parts[$who]) || ($r = $rule($who, $w['on'], false)) === null) {
                continue;
            }
            $cents = min($rest, $w['fee']);
            $out[] = $this->give($key, $p, $who, $cents, $r, $w['on'], self::weight($cents, $p['money']));
            $rest -= $cents;
        }

        return $out;
    }

    /** What the class was paid for when the line was counted as billed (with the receipts before it). */
    private function billedPart(string $line): int
    {
        return array_sum($this->held($line, class: true)) - array_sum(array_column(array_filter($this->books[$line] ?? [], fn (array $b) => ! $b['outside']), 'late'));
    }

    /** One basis row to pay, noted in the books. @param array<string, mixed> $p @param array{0: string, 1: int} $rule @return array<string, mixed> */
    private function give(string $piece, array $p, string $who, int $cents, array $rule, string $on, string $weight, bool $outside = false): array
    {
        $key = $piece.':'.$who;
        $b = &$this->books[$p['line']->id][$key];
        $b ??= ['piece' => $piece, 'profile' => $who, 'source' => $p['meta']['source'], 'fee' => 0, 'late' => 0, 'share' => 0, 'percents' => [], 'outside' => $outside];
        $b['fee'] += $cents;
        $b['late'] += $b['source'] === 'allocation' && ! isset($this->beforeBill[$p['line']->id][$piece]) ? $cents : 0;

        return ['source_key' => $key, 'profile_id' => $who, 'fee' => $cents, 'percent' => $rule[1], 'share' => Paisa::percentOf($cents, $rule[1]), 'rule_id' => $rule[0],
            'basis_on' => $on, 'weight_share' => $weight] + $p['meta'];
    }

    /** "0.5000": a part of an amount. */
    private static function weight(int $part, int $whole): string
    {
        return number_format(max(1, min(10000, intdiv($part * 10000 * 2 + $whole, 2 * $whole))) / 10000, 4, '.', '');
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
            ->get(['il.id', 'il.invoice_id', 'il.amount', 'il.enrollment_item_id', 'ft.kind', 'ei.course_id', 'ei.enrollment_id', 'e.program_id', 'e.student_id',
                DB::raw(self::FINISH.' AS finish_on'), DB::raw('GREATEST(ei.updated_at, e.updated_at) AS touched_on')])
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
     * Teachers of the line's course run with a payroll profile: profile id => [cents, weight share "0.5000", false]. Teachers without a
     * profile (or switched off without a last day) still take their weight (their part is simply not paid by payroll). Then the people who do not teach the class but have a
     * share of this very student: the whole amount, marked true (ShareTotals keeps all of them together within 100 %).
     *
     * @return array<string, array{0: int, 1: string, 2: bool}>
     */
    private function teacherParts(string $companyId, object $line, int $cents): array
    {
        $teachers = $this->teachersOf($companyId, (string) $line->enrollment_item_id);
        $weights = array_map(fn (array $t) => $t['weight'], $teachers);
        $total = array_sum($weights);
        $parts = $total > 0 ? Paisa::split($cents, $weights) : [];
        $out = [];
        foreach ($teachers as $userId => $t) {
            if ($t['profile'] === null || $t['weight'] <= 0 || ($parts[$userId] ?? 0) === 0) {
                continue;
            }
            $out[$t['profile']] = [$parts[$userId], number_format(intdiv($t['weight'] * 10000 * 2 + $total, 2 * $total) / 10000, 4, '.', ''), false];
        }
        $own = array_column($teachers, 'profile');
        foreach ($cents === 0 ? [] : ($this->picks[$line->student_id ?? ''] ?? []) as $pick) {
            if (! in_array($pick['profile'], $own, true) && in_array($pick['enrollment'], [null, $line->enrollment_id], true)) {
                $out[$pick['profile']] = [$cents, '1.0000', true];
            }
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
        if (! isset($this->teacherCache[$itemId])) {
            $this->loadTeachers($companyId, [$itemId]);
        }

        return $this->teacherCache[$itemId];
    }

    /** Fill the cache of teachersOf() for many course runs at once. @param list<string> $itemIds */
    public function loadTeachers(string $companyId, array $itemIds): void
    {
        $byItem = $this->linkQuery($companyId)->whereIn('l.enrollment_item_id', $itemIds)->get(['l.enrollment_item_id', 'l.teacher_id'])->groupBy('enrollment_item_id');
        $weights = DB::table('payroll_item_weights')->where('company_id', $companyId)->whereIn('enrollment_item_id', $itemIds)
            ->get(['enrollment_item_id', 'teacher_id', 'weight'])->keyBy(fn ($w) => $w->enrollment_item_id.'|'.$w->teacher_id);
        $missing = $byItem->flatten(1)->map(fn ($l) => (int) $l->teacher_id)->unique()->reject(fn ($id) => array_key_exists($id, $this->profileByUser))->values()->all();
        if ($missing !== []) {
            $found = DB::table('payroll_profiles')->where('company_id', $companyId)->whereIn('user_id', $missing)
                ->where(fn ($q) => $q->where('is_active', true)->orWhereNotNull('left_on'))->pluck('id', 'user_id');
            foreach ($missing as $id) {
                $this->profileByUser[$id] = $found[$id] ?? null;
            }
        }
        foreach ($itemIds as $itemId) {
            $this->teacherCache[$itemId] = [];
            foreach ($byItem->get($itemId, collect()) as $l) {
                $id = (int) $l->teacher_id;
                $this->teacherCache[$itemId][$id] = ['weight' => (int) ($weights->get($itemId.'|'.$id)?->weight ?? 1), 'profile' => $this->profileByUser[$id]];
            }
        }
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
