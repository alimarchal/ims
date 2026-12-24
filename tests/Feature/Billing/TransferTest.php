<?php

namespace Tests\Feature\Billing;

use App\Events\Students\StudentTransferred;
use App\Models\Academic\Enrollment;
use App\Models\Billing\Invoice;
use App\Services\Billing\PaymentService;
use App\Services\Enrollment\ScheduleGenerator;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

test('unissued schedule moves to the new branch and issued invoices stay', function () {
    $s = $this->student();
    $old = $this->as($this->branchA, function () use ($s) {
        $e = app(ScheduleGenerator::class)->create($s, $this->input(['joining_date' => '2027-03-15']), $this->owner);
        // pays the admission fee + 300 advance (sits on the scheduled course invoice)
        app(PaymentService::class)->collect($s, ['amount' => '800', 'method' => 'cash', 'mode' => 'auto', 'include_scheduled' => true], $this->owner);

        return $e;
    });

    DB::table('students')->where('id', $s->id)->update(['branch_id' => $this->branchB->id]);
    event(new StudentTransferred($s->id, $this->branchA->id, $this->branchB->id, $this->company->id, $this->branchB->id));

    $this->as($this->branchA, function () use ($old, $s) {
        $this->assertSame('transferred', $old->fresh()->status->value);
        $left = Invoice::query()->where('student_id', $s->id)->get();
        $this->assertCount(1, $left, 'only the issued admission invoice stays at the old branch');
        $this->assertSame('paid', $left[0]->status->value);
        $this->assertSame('300.00', app(PaymentService::class)->credit($s), 'the advance returns to credit at the old branch');
    });

    $this->as($this->branchB, function () use ($s) {
        $new = Enrollment::query()->where('student_id', $s->id)->with('items')->firstOrFail();
        $this->assertCount(2, $new->items);
        $this->assertNull($new->items[0]->room_id, 'the new branch assigns a seat');
        $invoices = Invoice::query()->where('student_id', $s->id)->orderBy('due_date')->get();
        $this->assertCount(3, $invoices, 'two courses + certificate, no second admission fee');
        $this->assertSame(['scheduled', 'scheduled', 'scheduled'], $invoices->map(fn ($i) => $i->status->value)->all());
        $this->assertSame('2027-03-15', $invoices[0]->due_date->toDateString());
    });
});

test('pending fees move along even when their fee type was switched off', function () {
    $s = $this->student();
    $this->as($this->branchA, fn () => app(ScheduleGenerator::class)->create($s, $this->input(['joining_date' => '2027-03-15']), $this->owner));

    // tuition and diploma are retired; a new tuition head with its own price takes over for new students
    $types = DB::table('fee_types')->where('company_id', $this->company->id);
    $old = (clone $types)->where('code', 'tuition')->first();
    (clone $types)->whereIn('code', ['tuition', 'diploma'])->update(['is_active' => false]);
    $new = (string) Str::uuid7();
    DB::table('fee_types')->insert(['id' => $new, 'code' => 'tuition2', 'name' => 'Tuition new', 'is_active' => true] + (array) $old);
    DB::table('fee_rates')->insert(['id' => (string) Str::uuid7(), 'company_id' => $this->company->id, 'fee_type_id' => $new, 'amount' => '9000.00',
        'effective_from' => '2025-01-01', 'created_at' => now(), 'updated_at' => now()]);

    DB::table('students')->where('id', $s->id)->update(['branch_id' => $this->branchB->id]);
    event(new StudentTransferred($s->id, $this->branchA->id, $this->branchB->id, $this->company->id, $this->branchB->id));

    $lines = DB::table('invoice_lines as l')->join('invoices as i', 'i.id', '=', 'l.invoice_id')->join('fee_types as f', 'f.id', '=', 'l.fee_type_id')
        ->where('i.branch_id', $this->branchB->id)->where('i.student_id', $s->id)->orderBy('f.code')->pluck('f.code')->all();
    $this->assertSame(['diploma', 'tuition', 'tuition'], $lines, 'each pending fee once, with its own fee type');
});

test('the old branch can still open its lists and documents after the student moved away', function () {
    $s = $this->student();
    [$e, $p] = $this->as($this->branchA, function () use ($s) {
        $e = app(ScheduleGenerator::class)->create($s, $this->input(['joining_date' => '2027-03-15']), $this->owner);

        return [$e, app(PaymentService::class)->collect($s, ['amount' => '800', 'method' => 'cash', 'mode' => 'auto', 'include_scheduled' => true], $this->owner)];
    });
    $invoice = $this->as($this->branchA, fn () => Invoice::query()->where('student_id', $s->id)->where('status', '!=', 'scheduled')->firstOrFail());
    DB::table('students')->where('id', $s->id)->update(['branch_id' => $this->branchB->id]);
    event(new StudentTransferred($s->id, $this->branchA->id, $this->branchB->id, $this->company->id, $this->branchB->id));

    $desk = $this->cashier('branch_manager');
    foreach (['/enrollments', '/invoices', '/payments', "/enrollments/{$e->id}", "/invoices/{$invoice->id}", "/payments/{$p->id}"] as $url) {
        $this->actingAs($desk)->get($url)->assertOk()->assertSee($s->admission_no);
    }
});
