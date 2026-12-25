<?php

namespace App\Services\Billing;

use App\Enums\PaymentMethod;
use App\Exceptions\RuleViolation;
use App\Models\Billing\CashClosing;
use App\Models\Billing\Payment;
use App\Models\Billing\Refund;
use App\Models\User;
use App\Services\Audit\AuditLogger;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

/**
 * Day book of one branch: receipts and refunds of a business day, totals by method and by cashier, expected cash in the drawer,
 * and the end-of-day close (counted cash, difference). After closing, that day (and earlier) is frozen for receipts/refunds.
 */
class CashBook
{
    public function __construct(private readonly AuditLogger $audit) {}

    /** @return array<string, mixed> */
    public function day(string $branchId, string $date): array
    {
        $payments = Payment::allBranches()->where('branch_id', $branchId)->where('received_on', $date)
            ->with(['student:id,admission_no,first_name,last_name', 'receiver:id,name'])
            ->orderBy('number')->get();
        $refunds = Refund::allBranches()->where('branch_id', $branchId)->where('refunded_on', $date)
            ->with(['payment:id,number,student_id', 'creator:id,name'])->orderBy('number')->get();

        $byMethod = [];
        foreach (PaymentMethod::cases() as $m) {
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

        $closing = CashClosing::allBranches()->with('closer:id,name')->where('branch_id', $branchId)->where('business_date', $date)->first();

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
            'last_closed' => CashClosing::allBranches()->where('branch_id', $branchId)->max('business_date'),
        ];
    }

    public function close(string $branchId, string $date, string|float $counted, ?string $note, User $actor): CashClosing
    {
        $day = CarbonImmutable::parse($date);
        if ($day->gt(CarbonImmutable::today())) {
            throw new RuleViolation('date_future', __('A future day cannot be closed.'));
        }

        return DbRules::guard(fn () => DB::transaction(function () use ($branchId, $day, $counted, $note, $actor) {
            // serialize with cashiers posting on this branch: lock the latest receipt rows of the day
            Payment::allBranches()->where('branch_id', $branchId)->where('received_on', $day->toDateString())->lockForUpdate()->get(['id']);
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
        }));
    }
}
