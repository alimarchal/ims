<?php

namespace App\Services\Billing;

use App\Enums\InvoiceStatus;
use App\Enums\PaymentMethod;
use App\Models\Billing\Invoice;
use App\Models\Billing\Payment;
use App\Models\Billing\Refund;
use App\Models\Student\Student;

/**
 * Student statement (ledger): issued invoices are debits, posted receipts credits, refunds debits again; running balance
 * (positive = the student owes, negative = advance). Void documents are left out (they never counted). Scheduled invoices are
 * listed separately as "upcoming". Branch scope: the current branch (or every accessible branch in "all branches" mode).
 * Three queries, whatever the history length.
 */
class StudentLedger
{
    /**
     * @param  string|null  $locale  'en' for the printed statement, which is in English
     * @return array{rows: list<array<string, mixed>>, upcoming: list<array<string, mixed>>, totals: array<string, string>}
     */
    public function statement(Student $student, ?string $locale = null): array
    {
        $rows = [];

        $invoices = Invoice::query()->where('student_id', $student->id)
            ->whereIn('status', [InvoiceStatus::Issued->value, InvoiceStatus::Partial->value, InvoiceStatus::Paid->value, InvoiceStatus::Scheduled->value])
            ->orderBy('issue_date')->orderBy('id')
            ->get(['id', 'number', 'status', 'issue_date', 'due_date', 'total', 'paid_amount', 'balance', 'enrollment_id']);

        $upcoming = [];
        foreach ($invoices as $i) {
            if ($i->status === InvoiceStatus::Scheduled) {
                $upcoming[] = ['id' => $i->id, 'issue_date' => $i->issue_date->toDateString(), 'due_date' => $i->due_date->toDateString(),
                    'total' => (string) $i->total, 'paid' => (string) $i->paid_amount, 'balance' => (string) $i->balance];

                continue;
            }
            $rows[] = ['date' => $i->issue_date->toDateString(), 'kind' => 'invoice', 'id' => $i->id, 'number' => $i->number,
                'text' => __('Invoice, due :date', ['date' => $i->due_date->format('d-M-Y')], $locale), 'debit' => (string) $i->total, 'credit' => '0.00',
                'status' => $i->status->value];
        }

        $payments = Payment::query()->where('student_id', $student->id)->where('status', 'posted')
            ->orderBy('received_on')->orderBy('id')->get(['id', 'number', 'received_on', 'method', 'amount', 'reference']);
        foreach ($payments as $p) {
            $rows[] = ['date' => $p->received_on->toDateString(), 'kind' => 'payment', 'id' => $p->id, 'number' => $p->number,
                'text' => __('Receipt (:method)', ['method' => $p->method->label($locale)], $locale).($p->reference ? ' '.$p->reference : ''),
                'debit' => '0.00', 'credit' => (string) $p->amount, 'status' => 'posted'];
        }

        $refunds = Refund::query()->where('status', 'posted')
            ->whereIn('payment_id', Payment::query()->select('id')->where('student_id', $student->id))
            ->get(['id', 'number', 'method', 'refunded_on', 'amount', 'reason']);
        foreach ($refunds as $r) {
            $rows[] = ['date' => $r->refunded_on->toDateString(), 'kind' => 'refund', 'id' => $r->id, 'number' => $r->number,
                'text' => $r->method === PaymentMethod::Transfer ? $r->reason : __('Refund: :reason', ['reason' => $r->reason], $locale), 'debit' => (string) $r->amount, 'credit' => '0.00', 'status' => 'posted'];
        }

        usort($rows, fn ($a, $b) => [$a['date'], $a['kind'] === 'invoice' ? 0 : 1] <=> [$b['date'], $b['kind'] === 'invoice' ? 0 : 1]);

        $balance = $debit = $credit = '0.00';
        foreach ($rows as &$row) {
            $debit = Money::add($debit, $row['debit']);
            $credit = Money::add($credit, $row['credit']);
            $balance = Money::sub(Money::add($balance, $row['debit']), $row['credit']);
            $row['balance'] = $balance;
        }
        unset($row);

        $upcomingTotal = array_reduce($upcoming, fn ($c, $u) => Money::add($c, $u['balance']), '0.00');

        return [
            'rows' => $rows,
            'upcoming' => $upcoming,
            'totals' => ['debit' => $debit, 'credit' => $credit, 'balance' => $balance, 'upcoming' => $upcomingTotal,
                'overdue' => (string) Invoice::query()->where('student_id', $student->id)->overdue()->sum('balance')],
        ];
    }
}
