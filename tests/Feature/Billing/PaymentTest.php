<?php

namespace Tests\Feature\Billing;

use App\Events\Billing\PaymentPosted;
use App\Events\Billing\PaymentVoided;
use App\Events\Billing\RefundIssued;
use App\Exceptions\RuleViolation;
use App\Models\Academic\Enrollment;
use App\Models\Billing\Invoice;
use App\Models\Billing\Payment;
use App\Models\Student\Student;
use App\Services\Billing\CashBook;
use App\Services\Billing\InvoiceService;
use App\Services\Billing\PaymentService;
use App\Services\Enrollment\ScheduleGenerator;
use Illuminate\Support\Facades\Event;

class PaymentTest extends BillingTestCase
{
    private Student $s;

    private Enrollment $e;

    protected function setUp(): void
    {
        parent::setUp();
        $this->s = $this->student();
        // joining 15 March: admission invoice (500) issued now, two course invoices (1000 + 1500) and certificate (300) scheduled
        $this->e = $this->as($this->branchA, fn () => app(ScheduleGenerator::class)->create($this->s, $this->input(['joining_date' => '2027-03-15', 'room_id' => null, 'slot_id' => null]), $this->owner));
    }

    private function pay(array $d): Payment
    {
        return $this->as($this->branchA, fn () => app(PaymentService::class)->collect($this->s, $d + ['method' => 'cash'], $this->owner));
    }

    /** @return list<array{0: string, 1: string, 2: string}> status, paid, balance in due order */
    private function invoices(): array
    {
        return $this->as($this->branchA, fn () => Invoice::query()->where('enrollment_id', $this->e->id)->orderBy('due_date')->get()
            ->map(fn ($i) => [$i->status->value, (string) $i->paid_amount, (string) $i->balance])->all());
    }

    public function test_partial_payment_and_oldest_first_allocation(): void
    {
        Event::fake([PaymentPosted::class]);
        $p = $this->pay(['amount' => '300', 'mode' => 'auto']);

        $this->assertSame('partial', $this->invoices()[0][0]);
        $this->assertSame('200.00', $this->invoices()[0][2]);
        $this->assertSame('0.00', $this->as($this->branchA, fn () => app(PaymentService::class)->credit($this->s)));
        $this->assertMatchesRegularExpression('/^RCT-.+-27-000001$/', $p->number);
        Event::assertDispatched(PaymentPosted::class, fn ($e) => $e->paymentId === $p->id && $e->branchId === $this->branchA->id);

        // more than due (only the admission invoice is issued): 200 settles it, the rest is advance credit
        $this->pay(['amount' => '1000', 'mode' => 'auto']);
        $this->assertSame('paid', $this->invoices()[0][0]);
        $this->assertSame('800.00', $this->as($this->branchA, fn () => app(PaymentService::class)->credit($this->s)));
    }

    public function test_advance_for_all_invoices_including_scheduled(): void
    {
        $this->pay(['amount' => '3300', 'mode' => 'auto', 'include_scheduled' => true]);

        $rows = $this->invoices();
        $this->assertSame(['paid', '500.00', '0.00'], $rows[0]);
        $this->assertSame(['scheduled', '1000.00', '0.00'], $rows[1], 'a scheduled invoice can be prepaid');
        $this->assertSame(['scheduled', '1500.00', '0.00'], $rows[2]);
        $this->assertSame(['scheduled', '300.00', '0.00'], $rows[3]);

        // when it is issued later it is paid at once
        $inv = $this->as($this->branchA, fn () => Invoice::query()->where('enrollment_id', $this->e->id)->where('status', 'scheduled')->orderBy('due_date')->first());
        $issued = $this->as($this->branchA, fn () => app(InvoiceService::class)->issue($inv));
        $this->assertSame('paid', $issued->status->value);
        $this->assertNotNull($issued->number);
    }

    public function test_manual_allocation_cannot_exceed_a_balance(): void
    {
        $first = $this->as($this->branchA, fn () => Invoice::query()->where('enrollment_id', $this->e->id)->orderBy('due_date')->first());

        try {
            $this->pay(['amount' => '900', 'mode' => 'manual', 'allocations' => [['invoice_id' => $first->id, 'amount' => '900']]]);
            $this->fail('expected refusal');
        } catch (RuleViolation $e) {
            $this->assertSame('invoice_overpaid', $e->reason);
        }
        $this->assertSame(0, $this->as($this->branchA, fn () => Payment::query()->count()), 'nothing written');

        $this->pay(['amount' => '900', 'mode' => 'manual', 'allocations' => [['invoice_id' => $first->id, 'amount' => '500']]]);
        $this->assertSame('paid', $this->invoices()[0][0]);
        $this->assertSame('400.00', $this->as($this->branchA, fn () => app(PaymentService::class)->credit($this->s)));
    }

    public function test_credit_is_applied_to_later_invoices(): void
    {
        $this->pay(['amount' => '1500', 'mode' => 'auto']);   // 500 admission + 1000 credit
        $inv = $this->as($this->branchA, fn () => Invoice::query()->where('enrollment_id', $this->e->id)->where('status', 'scheduled')->orderBy('due_date')->first());
        $this->as($this->branchA, fn () => app(InvoiceService::class)->issue($inv));

        $applied = $this->as($this->branchA, fn () => app(PaymentService::class)->applyCredit($this->s));
        $this->assertSame('1000.00', $applied);
        $this->assertSame('paid', $this->invoices()[1][0]);
        $this->assertSame('0.00', $this->as($this->branchA, fn () => app(PaymentService::class)->credit($this->s)));
    }

    public function test_void_reverses_the_allocations_and_refund_is_limited_to_credit(): void
    {
        Event::fake([PaymentVoided::class, RefundIssued::class]);
        $p = $this->pay(['amount' => '800', 'mode' => 'auto']);   // 500 allocated, 300 credit
        $svc = fn () => app(PaymentService::class);

        try {
            $this->as($this->branchA, fn () => $svc()->refund($p, '400', 'cash', 'overpaid', $this->owner));
            $this->fail('refund above the unallocated part must be refused');
        } catch (RuleViolation $e) {
            $this->assertSame('refund_too_high', $e->reason);
        }
        $r = $this->as($this->branchA, fn () => $svc()->refund($p, '300', 'cash', 'student asked', $this->owner));
        $this->assertMatchesRegularExpression('/^RFD-/', $r->number);
        Event::assertDispatched(RefundIssued::class);

        // a receipt with a posted refund cannot be voided
        try {
            $this->as($this->branchA, fn () => $svc()->void($p, 'mistake', $this->owner));
            $this->fail('expected refusal');
        } catch (RuleViolation $e) {
            $this->assertSame('payment_has_refunds', $e->reason);
        }

        $p2 = $this->pay(['amount' => '200', 'mode' => 'auto', 'include_scheduled' => true]);
        $this->assertSame('200.00', $this->invoices()[1][1]);
        $this->as($this->branchA, fn () => $svc()->void($p2, 'wrong student', $this->owner));
        $this->assertSame('0.00', $this->invoices()[1][1], 'void releases the money from the invoice');
        Event::assertDispatched(PaymentVoided::class, fn ($e) => $e->reason === 'wrong student');
    }

    public function test_voiding_a_paid_invoice_returns_the_money_as_credit(): void
    {
        $this->pay(['amount' => '500', 'mode' => 'auto']);
        $first = $this->as($this->branchA, fn () => Invoice::query()->where('enrollment_id', $this->e->id)->orderBy('due_date')->first());
        $this->as($this->branchA, fn () => app(InvoiceService::class)->void($first, 'admission fee waived', $this->owner));

        $this->assertSame('void', $this->invoices()[0][0]);
        $this->assertSame('500.00', $this->as($this->branchA, fn () => app(PaymentService::class)->credit($this->s)));
    }

    public function test_closed_day_blocks_receipts_and_voids(): void
    {
        $p = $this->pay(['amount' => '100', 'mode' => 'auto']);
        $this->as($this->branchA, fn () => app(CashBook::class)->close($this->branchA->id, '2027-03-01', '100', null, $this->owner));

        foreach ([fn () => $this->pay(['amount' => '50', 'mode' => 'auto']), fn () => $this->as($this->branchA, fn () => app(PaymentService::class)->void($p, 'x', $this->owner))] as $act) {
            try {
                $act();
                $this->fail('expected day_closed');
            } catch (RuleViolation $e) {
                $this->assertSame('day_closed', $e->reason);
            }
        }
        $day = $this->as($this->branchA, fn () => app(CashBook::class)->day($this->branchA->id, '2027-03-01'));
        $this->assertSame('0.00', $day['closing']['difference']);
        $this->assertSame('100.00', $day['totals']['expected_cash']);
    }

    public function test_receipt_numbers_are_sequential_per_branch(): void
    {
        $a1 = $this->pay(['amount' => '10', 'mode' => 'auto']);
        $a2 = $this->pay(['amount' => '10', 'mode' => 'auto']);
        $sb = $this->student($this->branchB, 'Bilal');
        $b1 = $this->as($this->branchB, fn () => app(PaymentService::class)->collect($sb, ['amount' => '10', 'method' => 'cash'], $this->owner));

        $this->assertStringEndsWith('-000001', $a1->number);
        $this->assertStringEndsWith('-000002', $a2->number);
        $this->assertStringEndsWith('-000001', $b1->number);
        $this->assertStringContainsString('-B2-', $b1->number);
        // a receipt with nothing open is pure advance
        $this->assertSame('10.00', $this->as($this->branchB, fn () => app(PaymentService::class)->credit($sb)));
    }
}
