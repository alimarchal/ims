<?php

namespace App\Services\Billing;

use App\Enums\PaymentMethod;
use App\Exceptions\RuleViolation;
use App\Models\Billing\CashClosing;
use App\Models\Billing\Payment;
use App\Models\Billing\Refund;
use App\Models\User;
use App\Services\Audit\AuditLogger;
use App\Services\NumberSequenceService;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

/**
 * Day book of one branch: receipts and refunds of a business day, totals by method and by cashier, expected cash in the drawer,
 * and the end-of-day close (counted cash, difference). After closing, that day (and earlier) is frozen for receipts/refunds until
 * somebody with cashbook.reopen opens it again. Advance that moved in or out with a student is no money of the day: it is left out.
 */
class CashBook
{
    public function __construct(private readonly AuditLogger $audit, private readonly NumberSequenceService $numbers) {}

    /** @return array<string, mixed> */
    public function day(string $branchId, string $date): array
    {
        $payments = Payment::allBranches()->where('branch_id', $branchId)->where('received_on', $date)->where('method', '<>', PaymentMethod::Transfer->value)
            ->with(['student:id,admission_no,first_name,last_name', 'receiver:id,name'])
            ->orderBy('number')->get();
        $refunds = Refund::allBranches()->where('branch_id', $branchId)->where('refunded_on', $date)->where('method', '<>', PaymentMethod::Transfer->value)
            ->with(['payment:id,number,student_id', 'creator:id,name'])->orderBy('number')->get();

        $byMethod = [];
        foreach (PaymentMethod::real() as $m) {
            $byMethod[$m->value] = ['method' => $m->value, 'label' => $m->label(), 'count' => 0, 'received' => '0.00', 'refunded' => '0.00', 'net' => '0.00'];
        }
        $byCashier = [];
        foreach ($payments as $p) {
            if ($p->status->value !== 'posted') {
                continue;
            }
            $m = &$byMethod[$p->method->value];
            $m['count']++;
            $m['received'] = Money::add($m['received'], (string) $p->amount);
            unset($m);
            $key = (string) $p->received_by;
            $byCashier[$key] ??= ['user' => $p->receiver?->name ?? '-', 'count' => 0, 'total' => '0.00'];
            $byCashier[$key]['count']++;
            $byCashier[$key]['total'] = Money::add($byCashier[$key]['total'], (string) $p->amount);
        }
        foreach ($refunds as $r) {
            if ($r->status->value === 'posted') {
                $byMethod[$r->method->value]['refunded'] = Money::add($byMethod[$r->method->value]['refunded'], (string) $r->amount);
            }
        }
        $received = $refunded = '0.00';
        foreach ($byMethod as &$m) {
            $m['net'] = Money::sub($m['received'], $m['refunded']);
            $received = Money::add($received, $m['received']);
            $refunded = Money::add($refunded, $m['refunded']);
        }
        unset($m);

        $closings = CashClosing::allBranches()->with(['closer:id,name', 'reopener:id,name'])->where('branch_id', $branchId)->where('business_date', $date)->orderBy('created_at')->get();
        $closing = $closings->firstWhere('reopened_at', null);
        $lastClosed = CashClosing::allBranches()->active()->where('branch_id', $branchId)->max('business_date');

        return [
            'date' => $date,
            'methods' => array_values(array_filter($byMethod, fn ($m) => $m['count'] > 0 || $m['refunded'] !== '0.00' || $m['method'] === 'cash')),
            'cashiers' => array_values($byCashier),
            'payments' => $payments->map(fn (Payment $p) => [
                'id' => $p->id, 'number' => $p->number, 'student' => $p->student?->full_name, 'admission_no' => $p->student?->admission_no,
                'method' => $p->method->value, 'method_label' => $p->method->label(), 'amount' => (string) $p->amount, 'status' => $p->status->value, 'reference' => $p->reference,
                'cashier' => $p->receiver?->name, 'time' => $p->created_at?->format('H:i'),
            ])->all(),
            'refunds' => $refunds->map(fn (Refund $r) => [
                'id' => $r->id, 'number' => $r->number, 'receipt' => $r->payment?->number, 'method' => $r->method->value,
                'amount' => (string) $r->amount, 'status' => $r->status->value, 'reason' => $r->reason, 'by' => $r->creator?->name,
            ])->all(),
            'totals' => ['received' => $received, 'refunded' => $refunded, 'net' => Money::sub($received, $refunded),
                'expected_cash' => $byMethod['cash']['net'], 'receipts' => $payments->where('status.value', 'posted')->count(),
                'voided' => $payments->where('status.value', 'void')->count()],
            'closing' => $closing ? ['counted_cash' => (string) $closing->counted_cash, 'expected_cash' => (string) $closing->expected_cash,
                'difference' => (string) $closing->difference, 'note' => $closing->note, 'closed_by' => $closing->closer?->name,
                'closed_at' => $closing->created_at?->toIso8601String()] : null,
            'reopened' => $closings->whereNotNull('reopened_at')->map(fn (CashClosing $c) => ['counted_cash' => (string) $c->counted_cash, 'closed_by' => $c->closer?->name,
                'by' => $c->reopener?->name, 'at' => $c->reopened_at?->toIso8601String(), 'reason' => $c->reopen_reason])->values()->all(),
            'last_closed' => $lastClosed,
        ];
    }

    public function close(string $branchId, string $date, string|float $counted, ?string $note, User $actor): CashClosing
    {
        $day = CarbonImmutable::parse($date);
        if ($day->gt(CarbonImmutable::today())) {
            throw new RuleViolation('date_future', __('A future day cannot be closed.'));
        }

        return DbRules::guard(fn () => DB::transaction(function () use ($branchId, $day, $counted, $note, $actor) {
            // wait for whoever is voiding or posting money of this day: the rows, then the counters every new receipt and refund goes through
            Payment::allBranches()->where('branch_id', $branchId)->where('received_on', $day->toDateString())->orderBy('id')->lockForUpdate()->get(['id']);
            Refund::allBranches()->where('branch_id', $branchId)->where('refunded_on', $day->toDateString())->orderBy('id')->lockForUpdate()->get(['id']);
            $this->numbers->hold('refund', $branchId, $day);
            $this->numbers->hold('receipt', $branchId, $day);
            $snapshot = $this->day($branchId, $day->toDateString());
            if ($snapshot['closing'] !== null) {
                throw new RuleViolation('day_closed', DbRules::message('day_closed'));
            }

            $c = new CashClosing(['business_date' => $day->toDateString(), 'expected_cash' => $snapshot['totals']['expected_cash'],
                'counted_cash' => PaymentService::money($counted), 'note' => $note ? mb_substr($note, 0, 255) : null]);
            $c->branch_id = $branchId;
            $c->closed_by = $actor->id;
            $c->save();

            $this->audit->log('cashbook.closed', $c, ['date' => $day->toDateString(), 'expected' => $c->expected_cash, 'counted' => $c->counted_cash]);

            return $c->refresh();
        }, 3));
    }

    /**
     * Open a closed day again. Only the last closed day: an earlier one would stay frozen by the days after it. The old closing is kept
     * as history; the day is closed again with a new count.
     */
    public function reopen(string $branchId, string $date, string $reason, User $actor): CashClosing
    {
        $reason = trim($reason);
        if ($reason === '') {
            throw new RuleViolation('reason_required', __('A reason is required.'));
        }

        return DbRules::guard(fn () => DB::transaction(function () use ($branchId, $date, $reason, $actor) {
            $closed = CashClosing::allBranches()->active()->where('branch_id', $branchId)->orderByDesc('business_date')->lockForUpdate()->first();
            if ($closed === null || $closed->business_date->toDateString() < $date) {
                throw new RuleViolation('day_not_closed', __('This day is not closed.'));
            }
            if ($closed->business_date->toDateString() > $date) {
                throw new RuleViolation('later_day_closed', __('Open :date first: it was closed after this day.', ['date' => $closed->business_date->format('d-M-Y')]));
            }

            $closed->forceFill(['reopened_at' => now(), 'reopened_by' => $actor->id, 'reopen_reason' => mb_substr($reason, 0, 255)])->save();
            $this->audit->log('cashbook.reopened', $closed, ['date' => $date, 'counted' => $closed->counted_cash, 'reason' => $reason]);

            return $closed;
        }, 3));
    }
}
