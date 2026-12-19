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

class ScheduleGeneratorTest extends BillingTestCase
{
    private function gen(): ScheduleGenerator
    {
        return app(ScheduleGenerator::class);
    }

    public function test_regular_plan_runs_on_working_days_and_builds_fee_events(): void
    {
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
    }

    public function test_holidays_and_weekly_off_days_are_skipped(): void
    {
        $this->as($this->branchA, function () {
            $h = new Holiday(['date' => '2027-03-03', 'name' => 'Test holiday', 'kind' => 'custom', 'is_closed' => true]);
            $h->company_id = $this->company->id;
            $h->save();
        });
        $plan = $this->as($this->branchA, fn () => $this->gen()->preview($this->input()))->toArray();

        $this->assertSame('2027-03-05', $plan['items'][0]['ends_on'], 'Wednesday 3rd is a holiday: 4 working days end on Friday');
        $this->assertSame(['2027-03-06', '2027-03-10'], [$plan['items'][1]['starts_on'], $plan['items'][1]['ends_on']]);
    }

    public function test_fast_track_books_two_slots_and_halves_the_days(): void
    {
        $plan = $this->as($this->branchA, fn () => $this->gen()->preview($this->input(['pace_plan_id' => $this->fast->id])))->toArray();

        $this->assertSame(2, $plan['slot_count']);
        $this->assertSame(['2027-03-01', '2027-03-02'], [$plan['items'][0]['starts_on'], $plan['items'][0]['ends_on']]);
        $this->assertSame(['2027-03-03', '2027-03-04'], [$plan['items'][1]['starts_on'], $plan['items'][1]['ends_on']]);
        $this->assertSame('09:00-11:00', $plan['items'][0]['time']);
    }

    public function test_create_writes_items_and_invoices_and_issues_what_is_due(): void
    {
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
    }

    public function test_rates_follow_the_invoice_date_unless_the_price_is_locked(): void
    {
        $open = $this->as($this->branchA, fn () => $this->gen()->preview($this->input(['joining_date' => '2027-03-15'])))->toArray();
        $locked = $this->as($this->branchA, fn () => $this->gen()->preview($this->input(['joining_date' => '2027-03-15', 'price_lock' => true])))->toArray();

        $this->assertSame('1500.00', $open['invoices'][2]['total'], 'course 2 is billed after the increase of 5 March');
        $this->assertSame('1000.00', $locked['invoices'][2]['total'], 'price lock: rates as of the enrolment day');
        $this->assertSame('2027-03-01', $locked['price_locked_as_of']);
    }

    public function test_discounts_apply_per_line_without_stacking_and_coupons_are_limited(): void
    {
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
    }

    public function test_discount_that_needs_approval_requires_the_permission(): void
    {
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
    }

    public function test_one_open_enrolment_per_program(): void
    {
        $s = $this->student();
        $this->as($this->branchA, fn () => $this->gen()->create($s, $this->input(['room_id' => null, 'slot_id' => null]), $this->owner));

        try {
            $this->as($this->branchA, fn () => $this->gen()->create($s, $this->input(['room_id' => null, 'slot_id' => null]), $this->owner));
            $this->fail('expected refusal');
        } catch (RuleViolation $e) {
            $this->assertSame('enrollment_exists', $e->reason);
        }
    }
}
