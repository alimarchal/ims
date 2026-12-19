<?php

namespace Tests\Feature\Billing;

use App\Events\Billing\InvoiceIssued;
use App\Exceptions\RuleViolation;
use App\Models\Academic\Enrollment;
use App\Models\Academic\EnrollmentItem;
use App\Models\Billing\Invoice;
use App\Models\Calendar\Holiday;
use App\Models\Fee\DiscountScheme;
use App\Services\Enrollment\ScheduleGenerator;
use Illuminate\Support\Facades\Event;

uses(ScheduleGeneratorTestHelpers::class);

test('regular plan runs on working days and builds fee events', function () {
    $plan = $this->as($this->branchA, fn () => $this->gen()->preview($this->input()))->toArray();

    $this->assertSame(1, $plan['slot_count']);
    $this->assertSame(['2027-03-01', '2027-03-04'], [$plan['items'][0]['starts_on'], $plan['items'][0]['ends_on']]);
    // Friday 5th, Saturday 6th, Sunday off, Monday 8th, Tuesday 9th
    $this->assertSame(['2027-03-05', '2027-03-09'], [$plan['items'][1]['starts_on'], $plan['items'][1]['ends_on']]);
    $this->assertSame(['opening', 'item:1', 'item:2', 'closing'], array_column($plan['invoices'], 'key'));
    $this->assertSame(['500.00', '1000.00', '1000.00', '300.00'], array_column($plan['invoices'], 'total'));
    $this->assertSame('2800.00', $plan['totals']['net']);
    $this->assertSame('0.00', end($plan['invoices'])['balance_after']);
    $this->assertSame('2027-03-09', end($plan['invoices'])['due_date']);
    // the board / exam charges are offered, not charged
    $this->assertNotEmpty($plan['optional_fees']);
    $this->assertSame(0, Enrollment::allBranches()->count(), 'preview writes nothing');
});

test('holidays and weekly off days are skipped', function () {
    $this->as($this->branchA, function () {
        $h = new Holiday(['date' => '2027-03-03', 'name' => 'Test holiday', 'kind' => 'custom', 'is_closed' => true]);
        $h->company_id = $this->company->id;
        $h->save();
    });
    $plan = $this->as($this->branchA, fn () => $this->gen()->preview($this->input()))->toArray();

    $this->assertSame('2027-03-05', $plan['items'][0]['ends_on'], 'Wednesday 3rd is a holiday: 4 working days end on Friday');
    $this->assertSame(['2027-03-06', '2027-03-10'], [$plan['items'][1]['starts_on'], $plan['items'][1]['ends_on']]);
});

test('fast track books two slots and halves the days', function () {
    $plan = $this->as($this->branchA, fn () => $this->gen()->preview($this->input(['pace_plan_id' => $this->fast->id])))->toArray();

    $this->assertSame(2, $plan['slot_count']);
    $this->assertSame(['2027-03-01', '2027-03-02'], [$plan['items'][0]['starts_on'], $plan['items'][0]['ends_on']]);
    $this->assertSame(['2027-03-03', '2027-03-04'], [$plan['items'][1]['starts_on'], $plan['items'][1]['ends_on']]);
    $this->assertSame('09:00-11:00', $plan['items'][0]['time']);
});

test('create writes items and invoices and issues what is due', function () {
    Event::fake([InvoiceIssued::class]);
    $student = $this->student();
    $e = $this->as($this->branchA, fn () => $this->gen()->create($student, $this->input(['joining_date' => '2027-03-15']), $this->owner));

    $this->as($this->branchA, function () use ($e) {
        $this->assertSame(2, EnrollmentItem::query()->where('enrollment_id', $e->id)->count());
        $invoices = Invoice::query()->where('enrollment_id', $e->id)->orderBy('due_date')->get();
        $this->assertCount(4, $invoices);
        // admission invoice issued at once with a legal number; course invoices wait for their issue date
        $this->assertSame('issued', $invoices[0]->status->value);
        $this->assertNotNull($invoices[0]->number);
        $this->assertSame('scheduled', $invoices[1]->status->value);
        $this->assertNull($invoices[1]->number);
        $this->assertSame('2027-03-10', $invoices[1]->issue_date->toDateString(), 'issued 5 lead days before the course');
        $this->assertSame('2027-03-15', $invoices[1]->due_date->toDateString());
    });
    Event::assertDispatched(InvoiceIssued::class, 1);
});

test('rates follow the invoice date unless the price is locked', function () {
    $open = $this->as($this->branchA, fn () => $this->gen()->preview($this->input(['joining_date' => '2027-03-15'])))->toArray();
    $locked = $this->as($this->branchA, fn () => $this->gen()->preview($this->input(['joining_date' => '2027-03-15', 'price_lock' => true])))->toArray();

    $this->assertSame('1500.00', $open['invoices'][2]['total'], 'course 2 is billed after the increase of 5 March');
    $this->assertSame('1000.00', $locked['invoices'][2]['total'], 'price lock: rates as of the enrolment day');
    $this->assertSame('2027-03-01', $locked['price_locked_as_of']);
});

test('discounts apply per line without stacking and coupons are limited', function () {
    $sibling = $this->as($this->branchA, fn () => DiscountScheme::query()->where('code', 'sibling')->firstOrFail());
    $flat = $this->as($this->branchA, fn () => DiscountScheme::query()->where('code', 'flat_500')->firstOrFail());
    $plan = $this->as($this->branchA, fn () => $this->gen()->preview($this->input(['discount_scheme_ids' => [$sibling->id, $flat->id]])))->toArray();

    // tuition 1000: 10% = 100 vs flat 500 -> the flat 500 wins; registration is not a tuition kind -> no discount
    $this->assertSame('500.00', $plan['invoices'][1]['discount']);
    $this->assertSame('0.00', $plan['invoices'][0]['discount']);
    $this->assertSame('1800.00', $plan['totals']['net']);

    $this->as($this->branchA, fn () => DiscountScheme::query()->where('code', 'welcome_2027')->update(['max_redemptions' => 1]));
    $this->as($this->branchA, fn () => $this->gen()->create($this->student(), $this->input(['coupon_code' => 'welcome2027']), $this->owner));
    try {
        $this->as($this->branchA, fn () => $this->gen()->create($this->student(null, 'Second'), $this->input(['coupon_code' => 'WELCOME2027']), $this->owner));
        $this->fail('second redemption must be refused');
    } catch (RuleViolation $e) {
        $this->assertSame('discount_exhausted', $e->reason);
    }
});

test('discount that needs approval requires the permission', function () {
    $merit = $this->as($this->branchA, fn () => DiscountScheme::query()->where('code', 'merit')->firstOrFail());
    $receptionist = $this->cashier();

    try {
        $this->as($this->branchA, fn () => $this->gen()->create($this->student(), $this->input(['discount_scheme_ids' => [$merit->id]]), $receptionist));
        $this->fail('expected refusal');
    } catch (RuleViolation $e) {
        $this->assertSame('discount_needs_approval', $e->reason);
    }
    $this->assertSame(0, $this->as($this->branchA, fn () => Enrollment::query()->count()));
    // the owner may grant it
    $this->as($this->branchA, fn () => $this->gen()->create($this->student(null, 'Zara'), $this->input(['discount_scheme_ids' => [$merit->id]]), $this->owner));
    $this->assertSame(1, $this->as($this->branchA, fn () => Enrollment::query()->count()));
});

test('one open enrolment per program', function () {
    $s = $this->student();
    $this->as($this->branchA, fn () => $this->gen()->create($s, $this->input(['room_id' => null, 'slot_id' => null]), $this->owner));

    try {
        $this->as($this->branchA, fn () => $this->gen()->create($s, $this->input(['room_id' => null, 'slot_id' => null]), $this->owner));
        $this->fail('expected refusal');
    } catch (RuleViolation $e) {
        $this->assertSame('enrollment_exists', $e->reason);
    }
});

trait ScheduleGeneratorTestHelpers
{
    private function gen(): ScheduleGenerator
    {
        return app(ScheduleGenerator::class);
    }
}
