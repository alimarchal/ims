<?php

namespace Tests\Feature\Accounting;

use App\Events\Billing\PaymentPosted;
use App\Exceptions\RuleViolation;
use App\Models\Billing\Invoice;
use App\Models\Billing\Payment;
use App\Models\Billing\Refund;
use App\Models\Fee\FeeType;
use App\Services\Billing\CashBook;
use App\Services\Billing\InvoiceService;
use App\Services\Billing\LateFeeService;
use App\Services\Billing\PaymentService;
use App\Services\Billing\StudentLedger;
use App\Services\Lifecycle\StudentHistory;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;

/*
 * Corrections of billing records from the screen to the ledger: waive a late fee, another due date, cancel a refund, open a closed day
 * again, and the advance that follows a student to another branch. After each one the books must still agree with billing.
 */

beforeEach(function () {
    $this->sound = fn () => expect($this->bridge()->verify($this->company->id)['problems'])->toBe([]);
    /** Balance (debit - credit) of an account, for one branch or the whole institute. */
    $this->account = function (string $code, $branch = null): string {
        $ledger = (int) DB::table('companies')->where('id', $this->company->id)->value('accounting_company_id');

        return number_format((float) DB::table('accounting_journal_entry_lines as l')->join('accounting_journal_entries as e', 'e.id', '=', 'l.journal_entry_id')
            ->join('accounting_chart_of_accounts as a', 'a.id', '=', 'l.chart_of_account_id')->where('a.company_id', $ledger)->where('a.account_code', $code)->where('e.status', 'posted')
            ->when($branch, fn ($q) => $q->where('e.branch_id', $this->ledgerBranchId($branch)))->sum(DB::raw('l.base_debit - l.base_credit')), 2, '.', '');
    };
    /** Admission invoice of 500 (100 paid) with a late fee of $amount. */
    $this->fined = function (string $amount): Invoice {
        [$s] = $this->billed($this->branchA, '100');

        return $this->as($this->branchA, function () use ($s, $amount) {
            $i = Invoice::query()->where('student_id', $s->id)->whereNotNull('number')->sole();
            app(InvoiceService::class)->addLine($i, FeeType::query()->where('kind', 'fine')->firstOrFail(), 'Late payment fine (due 06-Mar-2027)', $amount);

            return $i->refresh();
        });
    };
    $this->move = fn ($student, $user = null) => $this->actingAs($user ?? $this->owner)
        ->post("/students/{$student->id}/transfer", ['to_branch_id' => $this->branchB->id, 'effective_on' => '2027-03-01', 'reason' => 'Moved house'])->assertSessionHas('success');
});

test('a late fee is waived in parts, stays waived, and its income leaves the books', function () {
    $i = ($this->fined)('250');
    $user = $this->accountant($this->branchA);
    $waive = fn (string $n) => $this->actingAs($user)->post("/invoices/{$i->id}/waive-fine", ['amount' => $n, 'reason' => 'Was in hospital']);
    expect(($this->account)('4202'))->toBe('-250.00');

    $waive('150')->assertSessionHas('success');
    expect([(string) $i->refresh()->fine_total, (string) $i->balance])->toBe(['100.00', '500.00'])->and(($this->account)('4202'))->toBe('-100.00');
    $waive('100.01')->assertSessionHas('rule');
    $waive('100')->assertSessionHas('success');
    $waive('1')->assertSessionHas('rule');

    $line = DB::table('invoice_lines as l')->join('fee_types as t', 't.id', '=', 'l.fee_type_id')->where('l.invoice_id', $i->id)->where('t.kind', 'fine')->sole();
    expect($line->description)->toBe('Late payment fine (due 06-Mar-2027) (Rs 250.00 waived)')
        ->and([(string) $i->refresh()->total, (string) $i->balance, $i->status->value])->toBe(['500.00', '400.00', 'partial'])
        ->and(($this->account)('4202'))->toBe('0.00')->and(($this->account)('1104'))->toBe('400.00')
        // the nightly run does not charge it once more
        ->and($this->as($this->branchA, fn () => app(LateFeeService::class)->applyForCurrentBranch('2027-05-01')))->toBe(0)
        ->and(DB::table('activity_log')->where('event', 'invoice.fine_waived')->count())->toBe(2);
    ($this->sound)();

    $this->actingAs($this->cashier())->post("/invoices/{$i->id}/waive-fine", ['amount' => 1, 'reason' => 'Friend'])->assertForbidden();
});

test('only the unpaid part of a late fee can be waived, and doing so can settle the invoice', function () {
    $i = ($this->fined)('250');
    $this->as($this->branchA, fn () => app(PaymentService::class)->collect($i->student, ['amount' => '500', 'method' => 'cash', 'mode' => 'auto'], $this->owner));
    expect(InvoiceService::waivable($i->refresh()))->toBe('150.00');

    $this->as($this->branchA, fn () => app(InvoiceService::class)->waiveFine($i, null, 'Agreed with the father'));
    expect([$i->refresh()->status->value, (string) $i->balance, (string) $i->fine_total])->toBe(['paid', '0.00', '100.00']);
    expect(fn () => $this->as($this->branchA, fn () => app(InvoiceService::class)->waiveFine($i, '10', 'Again')))->toThrow(RuleViolation::class);
    ($this->sound)();
});

test('an issued invoice gets another due date, which decides about late fees', function () {
    [$s] = $this->billed($this->branchA, '100');
    $i = $this->as($this->branchA, fn () => Invoice::query()->where('student_id', $s->id)->whereNotNull('number')->sole());
    $set = fn (string $d, string $why = 'Salary comes on the 20th') => $this->actingAs($this->accountant($this->branchA))->post("/invoices/{$i->id}/due-date", ['due_date' => $d, 'reason' => $why]);

    $set('2027-03-20', '')->assertSessionHasErrors('reason');
    $set('2027-02-01')->assertSessionHas('rule');
    $set('2072-03-20')->assertSessionHasErrors('due_date');
    $set('2027-03-20')->assertSessionHas('success');
    expect($i->refresh()->due_date->toDateString())->toBe('2027-03-20')->and(DB::table('activity_log')->where('event', 'invoice.due_date_changed')->count())->toBe(1)
        ->and($this->as($this->branchA, fn () => app(LateFeeService::class)->applyForCurrentBranch('2027-03-20')))->toBe(0)
        ->and($this->as($this->branchA, fn () => app(LateFeeService::class)->applyForCurrentBranch('2027-04-10')))->toBe(1);

    $this->as($this->branchA, fn () => app(InvoiceService::class)->void($i, 'mistake', $this->owner));
    $set('2027-03-25')->assertSessionHas('rule');
    $this->actingAs($this->cashier())->post("/invoices/{$i->id}/due-date", ['due_date' => '2027-03-30', 'reason' => 'Please'])->assertForbidden();
});

test('a wrong refund is cancelled: the advance, the day book and the books are as before', function () {
    [$s, $id] = $this->billed($this->branchA, '2000');
    $cash = ($this->account)('1101');
    $day = fn () => $this->as($this->branchA, fn () => app(CashBook::class)->day($this->branchA->id, '2027-03-01')['totals']['expected_cash']);
    $r = $this->as($this->branchA, fn () => app(PaymentService::class)->refund(Payment::query()->findOrFail($id), '300', 'cash', 'left course', $this->owner));
    $user = $this->accountant($this->branchA);
    $cancel = fn () => $this->actingAs($user)->post("/payments/{$id}/refunds/{$r->id}/void", ['reason' => 'He took it as fee']);
    expect($day())->toBe('1700.00');

    $this->actingAs($this->cashier())->post("/payments/{$id}/refunds/{$r->id}/void", ['reason' => 'He took it as fee'])->assertForbidden();
    $cancel()->assertSessionHas('success');
    expect($day())->toBe('2000.00')->and(($this->account)('1101'))->toBe($cash)
        ->and($this->as($this->branchA, fn () => app(PaymentService::class)->credit($s)))->toBe('1500.00')
        ->and($r->refresh()->only(['status', 'void_reason', 'voided_by']))->toMatchArray(['void_reason' => 'He took it as fee', 'voided_by' => $user->id])
        ->and(DB::table('acc_postings')->where('source_id', $r->id)->where('status', 'posted')->count())->toBe(0);
    ($this->sound)();

    $cancel()->assertSessionHas('rule');
    // now the receipt itself can be voided too
    $this->as($this->branchA, fn () => app(PaymentService::class)->void(Payment::query()->findOrFail($id), 'typed twice', $this->owner));
    ($this->sound)();
});

test('a closed day is opened again by those who may, corrected and closed once more', function () {
    [, $id] = $this->billed($this->branchA, '2000');
    $this->travelTo('2027-03-02 10:00:00');
    $book = app(CashBook::class);
    $this->as($this->branchA, function () use ($book) {
        $book->close($this->branchA->id, '2027-03-01', '2000', null, $this->owner);
        $book->close($this->branchA->id, '2027-03-02', '0', null, $this->owner);
    });
    $manager = $this->cashier('branch_manager');
    $open = fn (string $d, $user = null) => $this->actingAs($user ?? $manager)->post('/cashbook/reopen', ['date' => $d, 'reason' => 'Closed too early']);
    $void = fn () => $this->as($this->branchA, fn () => app(PaymentService::class)->void(Payment::query()->findOrFail($id), 'wrong', $this->owner));

    $open('2027-03-02', $this->accountant($this->branchA))->assertForbidden();
    $open('2027-03-01')->assertSessionHas('rule');   // the 2nd is closed after it
    $open('2027-03-02')->assertSessionHas('success');
    $open('2027-03-02')->assertSessionHas('rule');
    expect($void)->toThrow(RuleViolation::class, 'closed up to 01-Mar-2027');
    $open('2027-03-01')->assertSessionHas('success');
    $void();

    $day = $this->as($this->branchA, function () use ($book) {
        $book->close($this->branchA->id, '2027-03-01', '0', null, $this->owner);

        return $book->day($this->branchA->id, '2027-03-01');
    });
    expect($day['closing']['counted_cash'])->toBe('0.00')->and($day['reopened'])->toHaveCount(1)
        ->and($day['reopened'][0])->toMatchArray(['counted_cash' => '2000.00', 'reason' => 'Closed too early', 'by' => $manager->name])
        ->and($day['last_closed'])->toStartWith('2027-03-01')
        ->and(DB::table('activity_log')->where('event', 'cashbook.reopened')->count())->toBe(2);
    expect(fn () => DB::table('cash_closings')->whereNull('reopened_at')->update(['counted_cash' => 5]))->toThrow(QueryException::class);
});

test('while the books of this month are closed nothing is cancelled that they could not follow', function () {
    $i = ($this->fined)('250');
    [, $id] = $this->billed($this->branchA, '2000');
    $r = $this->as($this->branchA, fn () => app(PaymentService::class)->refund(Payment::query()->findOrFail($id), '300', 'cash', 'left course', $this->owner));
    $this->bridge()->closePeriod($this->company->id, '2027-03');

    foreach ([
        fn () => app(PaymentService::class)->voidRefund($r, 'mistake', $this->owner),
        fn () => app(PaymentService::class)->void(Payment::query()->where('student_id', $i->student_id)->sole(), 'mistake', $this->owner),
        fn () => app(InvoiceService::class)->waiveFine($i, null, 'mistake'),
    ] as $change) {
        expect(fn () => $this->as($this->branchA, $change))->toThrow(RuleViolation::class, '03-2027 are closed');
    }
    ($this->sound)();

    // the next month is open: what was cancelled is booked there
    $this->travelTo('2027-04-02 10:00:00');
    $this->as($this->branchA, fn () => app(PaymentService::class)->voidRefund($r, 'mistake', $this->owner));
    ($this->sound)();
});

test('the advance follows a student to the new branch and pays the fees there', function () {
    Event::fake([PaymentPosted::class]); // moving money between branches must not look like a new payment
    [$s, $id] = $this->as($this->branchA, fn () => $this->billed($this->branchA, '800'));   // 500 admission + 300 advance
    $this->bridge()->syncPayment($this->company->id, $id);
    $cash = [($this->account)('1101', $this->branchA), ($this->account)('1101', $this->branchB)];
    Event::assertDispatchedTimes(PaymentPosted::class, 1);

    ($this->move)($s, $this->cashier());   // a receptionist who works in branch A only
    Event::assertDispatchedTimes(PaymentPosted::class, 1);

    [$out, $in] = [Refund::allBranches()->sole(), Payment::allBranches()->where('branch_id', $this->branchB->id)->sole()];
    expect([$out->method->value, (string) $out->amount, $out->branch_id])->toBe(['transfer', '300.00', $this->branchA->id])
        ->and([$in->method->value, (string) $in->amount, $in->from_refund_id, $in->student_id])->toBe(['transfer', '300.00', $out->id, $s->id])
        ->and($this->as($this->branchA, fn () => app(PaymentService::class)->credit($s)))->toBe('0.00');
    $first = $this->as($this->branchB, fn () => Invoice::query()->where('student_id', $s->id)->orderBy('due_date')->first());
    expect((string) $first->paid_amount)->toBe('300.00');

    // the cash stays in branch A, which owes it to branch B; nothing for the institute as a whole
    expect([($this->account)('1101', $this->branchA), ($this->account)('1101', $this->branchB)])->toBe($cash)
        ->and([($this->account)('1190', $this->branchA), ($this->account)('1190', $this->branchB), ($this->account)('1190')])->toBe(['-300.00', '300.00', '0.00'])
        ->and(($this->account)('1104', $this->branchA))->toBe('0.00');
    ($this->sound)();

    // no money of the day in either branch
    foreach ([[$this->branchA, '800.00'], [$this->branchB, '0.00']] as [$b, $received]) {
        $day = $this->as($b, fn () => app(CashBook::class)->day($b->id, '2027-03-01'));
        expect([$day['totals']['received'], $day['totals']['refunded']])->toBe([$received, '0.00']);
    }
    $statement = $this->as($this->branchB, fn () => app(StudentLedger::class)->statement($s->fresh()));
    expect($statement['totals']['balance'])->toBe('-300.00');
});

test('the advance first pays what the old branch is still owed', function () {
    [$s] = $this->billed($this->branchA, '100');
    // 700 more, put on the next fees only: the admission invoice keeps its 400
    $this->as($this->branchA, function () use ($s) {
        $next = Invoice::query()->where('student_id', $s->id)->where('status', 'scheduled')->orderBy('due_date')->first();
        app(PaymentService::class)->collect($s, ['amount' => '700', 'method' => 'cash', 'mode' => 'manual', 'allocations' => [['invoice_id' => $next->id, 'amount' => '700']]], $this->owner);
    });
    ($this->move)($s);

    expect($this->as($this->branchA, fn () => Invoice::query()->where('student_id', $s->id)->sole()->status->value))->toBe('paid')
        ->and((string) Payment::allBranches()->where('branch_id', $this->branchB->id)->sum('amount'))->toBe('300.00');
    ($this->sound)();
});

test('moved advance is undone only at the new branch, and then as a whole', function () {
    [$s, $id] = $this->billed($this->branchA, '800');
    ($this->move)($s);
    $out = Refund::allBranches()->sole();
    $in = Payment::allBranches()->where('branch_id', $this->branchB->id)->sole();

    expect(fn () => $this->as($this->branchA, fn () => app(PaymentService::class)->voidRefund($out, 'no', $this->owner)))->toThrow(RuleViolation::class, $in->number)
        ->and(fn () => $this->as($this->branchA, fn () => app(PaymentService::class)->void(Payment::query()->findOrFail($id), 'bounced', $this->owner)))->toThrow(RuleViolation::class, $in->number);

    $manager = $this->cashier('branch_manager', $this->branchB);
    $this->actingAs($manager)->post("/payments/{$in->id}/void", ['reason' => 'Cheque bounced'])->assertSessionHas('success');
    expect([$in->refresh()->status->value, $out->refresh()->status->value])->toBe(['void', 'void'])
        ->and($this->as($this->branchA, fn () => app(PaymentService::class)->credit($s)))->toBe('300.00')
        ->and(($this->account)('1190', $this->branchA))->toBe('0.00');
    ($this->sound)();
    $this->as($this->branchA, fn () => app(PaymentService::class)->void(Payment::query()->findOrFail($id), 'bounced', $this->owner));
    ($this->sound)();
});

test('moved advance is no collection in any figure and no method a cashier can choose', function () {
    [$s] = $this->billed($this->branchA, '800');
    ($this->move)($s);
    $manager = $this->cashier('branch_manager', $this->branchB);
    $this->actingAs($manager);

    expect($this->get('/collections')->assertOk()->inertiaProps('collected.amount') ?? '0.00')->toEqual('0.00');
    $this->get('/reports/fee-collection')->assertOk()->assertDontSee('"transfer"', false);
    $this->post('/payments', ['student_id' => $s->id, 'amount' => 10, 'method' => 'transfer', 'mode' => 'auto'])->assertSessionHasErrors('method');
    $in = Payment::allBranches()->where('branch_id', $this->branchB->id)->sole();
    $this->get("/payments/{$in->id}")->assertOk()->assertInertia(fn ($p) => $p->where('payment.method_label', 'Moved from another branch')->where('can.void', true)->etc());
    $this->get('/payments')->assertOk()->assertSee($in->number);
    $this->get("/payments/{$in->id}/pdf")->assertOk();

    // the student's history: one payment of 800; the move is not a payment and a refund of 300
    $events = collect(app(StudentHistory::class)->timeline($s->refresh(), $this->owner)['rows'] ?? app(StudentHistory::class)->timeline($s, $this->owner));
    expect($events->where('type', 'payment')->pluck('amount')->all())->toBe(['800.00']);
});

test('money work locks the student before invoices and receipts, like a transfer does', function () {
    [$s, $id] = $this->billed($this->branchA, '800');
    $locks = [];
    DB::listen(function ($q) use (&$locks) {
        if (preg_match('/from ["`]?(\w+)["`]?.* (for update|for key share|lock in share mode)$/i', $q->sql, $m)) {
            $locks[] = $m[1];
        }
    });
    $service = app(PaymentService::class);
    foreach ([
        fn () => $service->collect($s, ['amount' => '10', 'method' => 'cash', 'use_credit' => true], $this->owner),
        fn () => $service->applyCredit($s),
        fn () => $service->refund(Payment::query()->findOrFail($id), '10', 'cash', 'left', $this->owner),
        fn () => $service->void(Payment::query()->where('amount', '10')->sole(), 'wrong', $this->owner),
    ] as $work) {
        $locks = [];
        $this->as($this->branchA, $work);
        expect($locks[0] ?? null)->toBe('students');
    }
});
