<?php

namespace Tests\Feature\Schema;

use App\Enums\InvoiceStatus;
use App\Models\Billing\Invoice;
use App\Models\Billing\InvoiceLine;
use App\Models\Billing\Payment;
use App\Models\Billing\PaymentAllocation;
use App\Models\Billing\Refund;
use App\Models\Student\Student;
use Illuminate\Support\Facades\DB;

class BillingInvariantsTest extends SchemaTestCase
{
    private array $i;

    private function student(string $no = 'T-0001'): Student
    {
        $s = new Student;
        $s->forceFill(['admission_no' => $no, 'first_name' => 'Ali', 'last_name' => 'Awan', 'gender' => 'male',
            'status_id' => $this->idOf('student_statuses', $this->i['company']->id, 'active'), 'admitted_on' => '2026-11-01'])->save();

        return $s;
    }

    private function invoice(Student $s, string $number, string $status = 'issued'): Invoice
    {
        $inv = new Invoice;
        $inv->forceFill(['student_id' => $s->id, 'number' => $status === 'scheduled' ? null : $number, 'issue_date' => '2026-11-01',
            'due_date' => '2026-11-06', 'status' => $status])->save();

        return $inv;
    }

    private function line(Invoice $inv, string $feeType, string $unit, string $discount = '0'): InvoiceLine
    {
        $l = new InvoiceLine;
        $l->forceFill(['invoice_id' => $inv->id, 'fee_type_id' => $this->idOf('fee_types', $this->i['company']->id, $feeType),
            'description' => $feeType, 'unit_amount' => $unit, 'discount_amount' => $discount])->save();

        return $l;
    }

    private function payment(Student $s, string $number, string $amount): Payment
    {
        $p = new Payment;
        $p->forceFill(['student_id' => $s->id, 'number' => $number, 'received_on' => '2026-11-02', 'method' => 'cash', 'amount' => $amount,
            'received_by' => $this->i['owner']->id])->save();

        return $p;
    }

    private function allocate(Payment $p, Invoice $inv, string $amount): PaymentAllocation
    {
        $a = new PaymentAllocation;
        $a->forceFill(['payment_id' => $p->id, 'invoice_id' => $inv->id, 'amount' => $amount])->save();

        return $a;
    }

    public function test_totals_paid_amount_and_status_are_maintained_by_the_database(): void
    {
        $this->i = $this->institute();

        $this->as($this->i['company'], $this->i['branch'], function () {
            $s = $this->student();
            $inv = $this->invoice($s, 'INV-1');
            $this->line($inv, 'tuition', '3000', '500');
            $fine = $this->line($inv, 'late_fine', '200');

            $inv->refresh();
            $this->assertSame(['3000.00', '500.00', '200.00', '2700.00', '0.00', '2700.00'],
                [$inv->subtotal, $inv->discount_total, $inv->fine_total, $inv->total, $inv->paid_amount, $inv->balance]);
            $this->assertSame(InvoiceStatus::Issued, $inv->status);

            $fine->delete(); // unpaid invoice lines may still change
            $this->assertSame('2500.00', $inv->refresh()->total);

            $p1 = $this->payment($s, 'R-1', '2000');
            $this->allocate($p1, $inv, '2000');
            $inv->refresh();
            $this->assertSame([InvoiceStatus::Partial, '2000.00', '500.00'], [$inv->status, $inv->paid_amount, $inv->balance]);

            // over-allocation of a payment and over-payment of an invoice are rejected
            $other = $this->invoice($s, 'INV-2');
            $this->line($other, 'exam', '500');
            $this->assertDbRejects('payment_overallocated', fn () => $this->allocate($p1, $other, '1'));
            $p2 = $this->payment($s, 'R-2', '1000');
            $this->assertDbRejects('invoices_overpaid_chk', fn () => $this->allocate($p2, $inv, '600'));

            $this->allocate($p2, $inv, '500');
            $this->assertSame(InvoiceStatus::Paid, $inv->refresh()->status);

            // a settled invoice is frozen
            $this->assertDbRejects('invoice_locked', fn () => $this->line($inv, 'exam', '100'));
            $this->assertDbRejects('invoice_locked', fn () => InvoiceLine::query()->where('invoice_id', $inv->id)->update(['unit_amount' => 1]));
            $this->assertDbRejects('invoice_delete_forbidden', fn () => DB::table('invoices')->where('id', $inv->id)->delete());

            // receipts are immutable; voiding one re-opens the invoice
            $this->assertDbRejects('payment_immutable', fn () => DB::table('payments')->where('id', $p2->id)->update(['amount' => 999]));
            $this->assertDbRejects('delete_forbidden', fn () => DB::table('payments')->where('id', $p2->id)->delete());
            $p2->forceFill(['status' => 'void', 'voided_at' => now(), 'void_reason' => 'Wrong student', 'voided_by' => $this->i['owner']->id])->save();
            $inv->refresh();
            $this->assertSame([InvoiceStatus::Partial, '2000.00'], [$inv->status, $inv->paid_amount]);
            $this->assertDbRejects('payment_void', fn () => DB::table('payments')->where('id', $p2->id)->update(['reference' => 'x']));
            $this->assertDbRejects('allocation_invalid', fn () => $this->allocate($p2, $other, '100'));

            // refunds come out of unallocated credit only
            $p3 = $this->payment($s, 'R-3', '1500');
            $this->allocate($p3, $other, '500');
            $refund = new Refund;
            $this->assertDbRejects('payment_overallocated', fn () => $refund->forceFill(['payment_id' => $p3->id, 'number' => 'RF-1', 'method' => 'cash',
                'amount' => '1001', 'refunded_on' => '2026-11-03', 'reason' => 'Too much', 'created_by' => $this->i['owner']->id])->save());
            (new Refund)->forceFill(['payment_id' => $p3->id, 'number' => 'RF-2', 'method' => 'cash', 'amount' => '1000', 'refunded_on' => '2026-11-03',
                'reason' => 'Advance returned', 'created_by' => $this->i['owner']->id])->save();
            $this->assertDbRejects('payment_has_refunds', fn () => DB::table('payments')->where('id', $p3->id)
                ->update(['status' => 'void', 'voided_at' => now(), 'void_reason' => 'x']));
        });
    }

    public function test_scheduled_invoice_rules_void_and_cross_student_allocation(): void
    {
        $this->i = $this->institute();

        $this->as($this->i['company'], $this->i['branch'], function () {
            $s = $this->student();
            $sched = $this->invoice($s, '-', 'scheduled');
            $this->line($sched, 'tuition', '3000');
            $this->assertNull($sched->refresh()->number);
            $this->assertSame(InvoiceStatus::Scheduled, $sched->status);

            // prepaying a scheduled invoice keeps it scheduled until it is issued, then the trigger settles the status
            $p = $this->payment($s, 'R-1', '3000');
            $this->allocate($p, $sched, '3000');
            $this->assertSame(InvoiceStatus::Scheduled, $sched->refresh()->status);
            $this->assertDbRejects('invoices_number_chk', fn () => DB::table('invoices')->where('id', $sched->id)->update(['status' => 'issued']));
            DB::table('invoices')->where('id', $sched->id)->update(['status' => 'issued', 'number' => 'INV-9']);
            $this->assertSame(InvoiceStatus::Paid, $sched->refresh()->status);
            $this->assertDbRejects('invoice_immutable', fn () => DB::table('invoices')->where('id', $sched->id)->update(['status' => 'scheduled']));

            // an unpaid scheduled invoice may be deleted (schedule rebuild), lines cascade
            $tmp = $this->invoice($s, '-', 'scheduled');
            $this->line($tmp, 'exam', '500');
            $tmp->delete();
            $this->assertSame(0, InvoiceLine::query()->where('invoice_id', $tmp->id)->count());

            // void needs a reason and nothing paid; a void invoice never changes again
            $v = $this->invoice($s, 'INV-10');
            $this->line($v, 'exam', '500');
            $this->assertDbRejects('invoices_void_chk', fn () => DB::table('invoices')->where('id', $v->id)->update(['status' => 'void']));
            DB::table('invoices')->where('id', $v->id)->update(['status' => 'void', 'voided_at' => now(), 'void_reason' => 'Entered twice']);
            $this->assertDbRejects('invoice_void', fn () => DB::table('invoices')->where('id', $v->id)->update(['due_date' => '2026-12-01']));

            // a payment of student B can never settle an invoice of student A
            $other = $this->student('T-0002');
            $pb = $this->payment($other, 'R-2', '500');
            $open = $this->invoice($s, 'INV-11');
            $this->line($open, 'exam', '500');
            $this->assertDbRejects('allocation_invalid', fn () => $this->allocate($pb, $open, '500'));
        });
    }
}
