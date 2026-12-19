<?php

/*
 * A coupon redemption is written in the enrolment transaction: if the enrolment fails after the coupon was taken, the
 * coupon is not used up (the last use of a capped coupon stays available).
 */

use App\Models\Billing\Invoice;
use App\Services\Enrollment\ScheduleGenerator;
use Illuminate\Support\Facades\DB;

test('a failed enrolment does not use up the coupon', function () {
    $coupon = $this->shared($this->offer(), max: 1);
    $s = $this->student();
    $tables = fn () => collect(['coupon_redemptions', 'enrollments', 'enrollment_discounts', 'invoices', 'invoice_lines'])
        ->mapWithKeys(fn ($t) => [$t => DB::table($t)->count()])->all();
    $before = $tables();

    $armed = true;
    Invoice::created(function () use (&$armed) {
        if ($armed) {
            throw new RuntimeException('injected failure after the coupon was taken');
        }
    });
    $enrol = fn () => $this->as($this->branchA, fn () => app(ScheduleGenerator::class)->create($s, $this->input(['coupon_code' => $coupon->code]), $this->owner));

    expect($enrol)->toThrow(RuntimeException::class);
    expect($tables())->toBe($before);

    $armed = false;
    $enrol();
    expect(DB::table('coupon_redemptions')->where('coupon_id', $coupon->id)->count())->toBe(1);
});
