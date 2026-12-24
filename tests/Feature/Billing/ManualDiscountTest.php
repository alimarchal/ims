<?php

namespace Tests\Feature\Billing;

use App\Models\Billing\InvoiceLine;
use App\Models\Fee\EnrollmentDiscount;
use App\Models\Platform\Setting;
use App\Services\Billing\BillingSettings;
use App\Services\Billing\Money;
use App\Services\Enrollment\ManualDiscount;
use Illuminate\Support\Facades\DB;

uses(ManualDiscountTestHelpers::class);

test('percent comes off every fee line and is stored, linked and audited', function () {
    $plan = $this->preview(['type' => 'percent', 'value' => '10']);
    $this->assertSame(['gross' => '2800.00', 'discount' => '280.00', 'net' => '2520.00'], $plan['totals']);
    $this->assertSame('280.00', $plan['discounts'][0]['total']);
    $this->assertTrue($plan['discounts'][0]['manual']);

    $s = $this->student();
    $id = $this->actingAs($this->cashier('branch_manager'))->postJson('/enrollments', $this->input(['student_id' => $s->id,
        'manual_discount' => ['type' => 'percent', 'value' => '10', 'scope' => 'plan', 'note' => 'Teacher\'s son']]))->assertCreated()->json('enrollment_id');
    $this->as($this->branchA, function () use ($id) {
        $d = EnrollmentDiscount::query()->where('enrollment_id', $id)->sole();
        $this->assertTrue($d->isManual());
        $this->assertSame(['10.00', 'plan', 'Teacher\'s son'], [(string) $d->value, $d->manual_scope, $d->note]);
        $this->assertSame('280.00', Money::norm(InvoiceLine::query()->where('enrollment_discount_id', $d->id)->sum('discount_amount')));
    });
    $this->assertTrue(DB::table('activity_log')->where('event', 'enrollment.manual_discount')->where('subject_id', $id)->exists());
});

test('a flat amount once over the plan is spread without losing a rupee', function () {
    $plan = $this->preview(['type' => 'flat', 'value' => '500', 'scope' => 'plan']);
    $this->assertSame('500.00', $plan['totals']['discount']);
    foreach ($plan['invoices'] as $inv) {
        $this->assertStringEndsWith('.00', $inv['discount'], 'whole rupees stay whole');
        $this->assertGreaterThanOrEqual(0, (float) $inv['total']);
    }
});

test('a flat amount per course touches only the courses and never goes below zero', function () {
    $this->assertSame('200.00', $this->preview(['type' => 'flat', 'value' => '100', 'scope' => 'course'])['totals']['discount']);
    $big = $this->preview(['type' => 'flat', 'value' => '5000', 'scope' => 'course']);
    $this->assertSame('2000.00', $big['totals']['discount']);
    $this->assertSame('800.00', $big['totals']['net']);
});

test('the better of scheme and manual wins per line, the flat amount stays whole and fines are never touched', function () {
    $line = fn (string $kind, string $unit, string $scheme = '0.00') => ['fee_kind' => $kind, 'qty' => 1, 'unit_amount' => $unit, 'discount_amount' => $scheme,
        'amount' => Money::sub($unit, $scheme), 'discount_scheme_id' => $scheme === '0.00' ? null : 'scheme', 'manual_discount' => false, 'item_sequence' => 1];
    $invoices = [['lines' => [$line('tuition', '1000.00', '400.00'), $line('tuition', '1000.00'), $line('fine', '200.00')]]];

    $this->as($this->branchA, function () use ($invoices) {
        $settings = BillingSettings::for($this->company->id, $this->branchA->id);
        $flat = ManualDiscount::from(['type' => 'flat', 'value' => '500', 'scope' => 'plan'], $settings)->apply($invoices, $settings)[0]['lines'];
        $this->assertSame(['400.00', '500.00', '0.00'], array_column($flat, 'discount_amount'));
        $this->assertSame(['scheme', null, null], array_column($flat, 'discount_scheme_id'));

        $percent = ManualDiscount::from(['type' => 'percent', 'value' => '50'], $settings)->apply($invoices, $settings)[0]['lines'];
        $this->assertSame(['500.00', '500.00', '0.00'], array_column($percent, 'discount_amount'));
    });
    $this->assertSame([34, 33, 33], array_values(ManualDiscount::proportional(100, ['a' => 101, 'b' => 101, 'c' => 101])));
});

test('switch, cap, reason and permission are enforced on the server', function () {
    $mgr = $this->cashier('branch_manager');
    $post = fn (array $m, $user = null) => $this->actingAs($user ?? $mgr)->postJson('/enrollments', $this->input(['student_id' => $this->student()->id, 'manual_discount' => $m]));

    $post(['type' => 'percent', 'value' => '10'])->assertUnprocessable()->assertJsonValidationErrors('manual_discount.note');
    $post(['type' => 'percent', 'value' => '120', 'note' => 'x'])->assertUnprocessable()->assertJsonValidationErrors('manual_discount.value');

    $this->as($this->branchA, fn () => Setting::put('billing.manual_discount_max_percent', 20));
    $post(['type' => 'percent', 'value' => '25', 'note' => 'x'])->assertUnprocessable()->assertJsonPath('reason', 'manual_discount_over_cap');
    $post(['type' => 'flat', 'value' => '600', 'scope' => 'plan', 'note' => 'x'])->assertUnprocessable()->assertJsonPath('reason', 'manual_discount_over_cap');
    $post(['type' => 'percent', 'value' => '20', 'note' => 'x'])->assertCreated();

    $this->as($this->branchA, fn () => Setting::put('billing.manual_discount_enabled', false));
    $post(['type' => 'percent', 'value' => '10', 'note' => 'x'])->assertUnprocessable()->assertJsonPath('reason', 'manual_discount_disabled');
});

test('someone without the approval permission cannot give a manual discount', function () {
    $user = $this->cashier();
    if ($user->can('enrollments.approve_discount')) {
        $this->markTestSkipped('the receptionist role may approve discounts in this catalogue');
    }
    $this->actingAs($user)->postJson('/enrollments', $this->input(['student_id' => $this->student()->id, 'manual_discount' => ['type' => 'percent', 'value' => '10', 'note' => 'x']]))
        ->assertUnprocessable()->assertJsonPath('reason', 'discount_needs_approval');
});

trait ManualDiscountTestHelpers
{
    private function preview(array $manual): array
    {
        return $this->actingAs($this->cashier('branch_manager'))->postJson('/enrollments/preview', $this->input(['manual_discount' => $manual]))->assertOk()->json('plan');
    }
}
