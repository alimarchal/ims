<?php

/*
 * ACID proof for the multi-step writes of billing: a failure injected at the LAST step of each operation must leave the
 * database exactly as before (no half enrolment, no receipt without allocations, no consumed receipt number, no half
 * transfer), and an accidental double submit must not create a second document.
 */

use App\Events\Students\StudentTransferred;
use App\Models\Academic\Enrollment;
use App\Models\Billing\Invoice;
use App\Models\Billing\Payment;
use App\Models\Billing\PaymentAllocation;
use App\Services\Billing\PaymentService;
use App\Services\Enrollment\ScheduleGenerator;
use App\Services\Students\StudentService;
use App\Support\Rbac\DefaultRoles;
use Illuminate\Contracts\Events\ShouldDispatchAfterCommit;
use Illuminate\Support\Facades\DB;

/** Row counts of every table a billing operation writes (plus the numbering and audit trail). */
function billingFingerprint(): array
{
    return collect(['enrollments', 'enrollment_items', 'enrollment_discounts', 'invoices', 'invoice_lines', 'payments', 'payment_allocations',
        'student_transfers', 'activity_log', 'number_sequences'])
        ->filter(fn ($t) => DB::getSchemaBuilder()->hasTable($t))
        ->mapWithKeys(fn ($t) => [$t => $t === 'number_sequences' ? (string) DB::table($t)->sum('next_value') : DB::table($t)->count()])
        ->all() + ['students.branch_id' => DB::table('students')->orderBy('id')->pluck('branch_id')->implode(',')];
}

/** Arms a failure on the model event; disarm with failOn(null). (Model boot listeners such as the tenant scope stay.) */
function failOn(?string $model, string $event = 'created'): void
{
    static $armed = [];
    $GLOBALS['__ims_fail_on'] = $model;
    if ($model !== null && ! isset($armed[$model.$event.spl_object_id(app())])) {
        $armed[$model.$event.spl_object_id(app())] = true;
        $model::$event(function () use ($model) {
            if (($GLOBALS['__ims_fail_on'] ?? null) === $model) {
                throw new RuntimeException("injected failure on {$model}");
            }
        });
    }
}

afterEach(fn () => failOn(null));

test('enrolment + course runs + fee schedule roll back together when the last invoice fails', function () {
    $s = $this->student();
    $before = billingFingerprint();
    failOn(Invoice::class);

    expect(fn () => $this->as($this->branchA, fn () => app(ScheduleGenerator::class)->create($s, $this->input(), $this->owner)))
        ->toThrow(RuntimeException::class, 'injected failure');

    expect(billingFingerprint())->toBe($before);
});

test('a receipt rolls back with its allocations and does not consume a receipt number', function () {
    $s = $this->student();
    $this->as($this->branchA, fn () => app(ScheduleGenerator::class)->create($s, $this->input(), $this->owner));
    $before = billingFingerprint();

    failOn(PaymentAllocation::class);
    expect(fn () => $this->as($this->branchA, fn () => app(PaymentService::class)->collect($s, ['amount' => '500', 'method' => 'cash'], $this->owner)))
        ->toThrow(RuntimeException::class);
    expect(billingFingerprint())->toBe($before);

    failOn(null);
    $p = $this->as($this->branchA, fn () => app(PaymentService::class)->collect($s, ['amount' => '500', 'method' => 'cash'], $this->owner));
    expect($p->number)->toEndWith('000001'); // gapless: the rolled-back attempt left no hole
});

test('a branch transfer is all or nothing: if the new branch cannot take the enrolment, nothing moves', function () {
    $s = $this->student();
    $e = $this->as($this->branchA, fn () => app(ScheduleGenerator::class)->create($s, $this->input(['joining_date' => '2027-03-15']), $this->owner));
    $before = billingFingerprint();

    // the new branch's enrolment fails at its last step
    Enrollment::created(function (Enrollment $new) {
        if ($new->branch_id === $this->branchB->id) {
            throw new RuntimeException('injected failure at the new branch');
        }
    });

    expect(fn () => $this->as($this->branchA, fn () => app(StudentService::class)->transfer($s->fresh(), $this->branchB->id, now()->toDateString(), 'moving', $this->owner)))
        ->toThrow(RuntimeException::class);

    expect(billingFingerprint())->toBe($before)
        ->and($this->as($this->branchA, fn () => $e->fresh()->status->value))->toBe('active');
});

test('the transfer event moves enrolments inside the transfer transaction', function () {
    expect(class_implements(StudentTransferred::class))->not->toHaveKey(ShouldDispatchAfterCommit::class);
});

test('a double submitted enrolment or receipt creates one document and replays the first answer', function () {
    DefaultRoles::sync();
    config(['ims.security.duplicate_window' => 15]);
    $clerk = $this->cashier('receptionist');
    $s = $this->student();

    $body = $this->input(['student_id' => $s->id, 'payment' => ['amount' => 1500, 'method' => 'cash', 'scope' => 'all']]);
    $first = $this->actingAs($clerk)->postJson('/enrollments', $body)->assertCreated();
    $second = $this->actingAs($clerk)->postJson('/enrollments', $body)->assertCreated()->assertHeader('X-Idempotent-Replay', '1');
    expect($second->json('enrollment_id'))->toBe($first->json('enrollment_id'))
        ->and($this->as($this->branchA, fn () => Enrollment::query()->count()))->toBe(1)
        ->and($this->as($this->branchA, fn () => Payment::query()->count()))->toBe(1);

    $pay = ['student_id' => $s->id, 'amount' => 100, 'method' => 'cash', 'mode' => 'auto'];
    $a = $this->actingAs($clerk)->postJson('/payments', $pay)->assertSuccessful();
    $this->actingAs($clerk)->postJson('/payments', $pay)->assertSuccessful()->assertHeader('X-Idempotent-Replay', '1');
    expect($this->as($this->branchA, fn () => Payment::query()->count()))->toBe(2);

    // something else saved in between (other student, other page) does not make the repeat a new receipt
    $this->actingAs($clerk)->postJson('/payments', ['student_id' => $this->student(null, 'Bilal')->id] + $pay)->assertSuccessful();
    $this->actingAs($clerk)->postJson('/payments', $pay)->assertHeader('X-Idempotent-Replay', '1');
    expect($this->as($this->branchA, fn () => Payment::query()->count()))->toBe(3);

    // a different amount is a different receipt; an explicit idempotency key also dedupes across bodies' retries
    $this->actingAs($clerk)->postJson('/payments', ['amount' => 101] + $pay)->assertSuccessful()->assertHeaderMissing('X-Idempotent-Replay');
    $key = ['X-Idempotency-Key' => 'pay-'.str_repeat('a', 20)];
    $this->actingAs($clerk)->withHeaders($key)->postJson('/payments', ['amount' => 102] + $pay)->assertSuccessful();
    $this->actingAs($clerk)->withHeaders($key)->postJson('/payments', ['amount' => 102] + $pay)->assertHeader('X-Idempotent-Replay', '1');
    expect($this->as($this->branchA, fn () => Payment::query()->count()))->toBe(5);
});

test('"pay first" pays the first invoice that is not free', function () {
    DefaultRoles::sync();
    $s = $this->student();
    $body = $this->input(['student_id' => $s->id, 'coupon_code' => 'WELCOME2027', 'payment' => ['amount' => 1000, 'method' => 'cash', 'scope' => 'first']]);
    $id = $this->actingAs($this->cashier())->postJson('/enrollments', $body)->assertCreated()->json('enrollment_id');

    $rows = DB::table('invoices')->where('enrollment_id', $id)->orderBy('due_date')->orderBy('issue_date')->orderBy('id')->get(['total', 'paid_amount'])
        ->map(fn ($r) => [(float) $r->total, (float) $r->paid_amount])->all();
    expect($rows[0])->toBe([0.0, 0.0])->and($rows[1])->toBe([1000.0, 1000.0]);
});

test('a refused or invalid submit is not remembered and can be corrected and sent again', function () {
    DefaultRoles::sync();
    config(['ims.security.duplicate_window' => 15]);
    $clerk = $this->cashier('receptionist');
    $s = $this->student();

    $bad = ['student_id' => $s->id, 'amount' => 0, 'method' => 'cash', 'mode' => 'auto'];
    $this->actingAs($clerk)->postJson('/payments', $bad)->assertUnprocessable();
    $this->actingAs($clerk)->postJson('/payments', $bad)->assertUnprocessable()->assertHeaderMissing('X-Idempotent-Replay');
});
