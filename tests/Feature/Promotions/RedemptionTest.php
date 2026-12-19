<?php

namespace Tests\Feature\Promotions;

use App\Exceptions\RuleViolation;
use App\Models\Academic\Enrollment;
use App\Models\Student\Student;
use App\Services\Enrollment\ScheduleGenerator;
use Illuminate\Support\Facades\DB;

class RedemptionTest extends PromotionsTestCase
{
    private function enrol(Student $s, ?string $code, array $extra = []): Enrollment
    {
        return $this->as($this->branchA, fn () => app(ScheduleGenerator::class)->create($s, $this->input(['coupon_code' => $code] + $extra), $this->owner));
    }

    /** @return array<string, mixed> a second enrolment of the same student must not clash on the seat */
    private function noSeat(): array
    {
        return ['room_id' => null, 'slot_id' => null];
    }

    private function reason(callable $fn): string
    {
        try {
            $fn();
        } catch (RuleViolation $e) {
            return $e->reason;
        }

        return 'none';
    }

    public function test_coupon_gives_the_discount_and_records_the_redemption(): void
    {
        $offer = $this->offer();
        $coupon = $this->shared($offer);
        $s = $this->student();

        $plan = $this->as($this->branchA, fn () => app(ScheduleGenerator::class)->preview($this->input(['coupon_code' => strtolower($coupon->code), 'student_id' => $s->id])))->toArray();
        $this->assertSame('100.00', $plan['invoices'][0]['discount'], '20% of the 500 registration fee');
        $this->assertSame(0, DB::table('coupon_redemptions')->count(), 'a preview never records anything');

        $e = $this->enrol($s, $coupon->code);

        $r = DB::table('coupon_redemptions')->first();
        $this->assertSame($coupon->id, $r->coupon_id);
        $this->assertSame($s->id, $r->student_id);
        $this->assertSame($e->id, $r->enrollment_id);
        $this->assertNotNull($r->enrollment_discount_id);
        $this->assertEquals(100, DB::table('invoice_lines')->where('enrollment_discount_id', $r->enrollment_discount_id)->sum('discount_amount'));
    }

    public function test_a_pasted_qr_link_works_like_the_code(): void
    {
        $coupon = $this->shared($this->offer());
        $s = $this->student();

        $this->enrol($s, 'https://ims.example/o/'.$coupon->code);

        $this->assertSame(1, DB::table('coupon_redemptions')->where('coupon_id', $coupon->id)->count());
    }

    public function test_shared_coupon_cap_is_enforced(): void
    {
        $coupon = $this->shared($this->offer(), max: 1);
        $this->enrol($this->student(), $coupon->code);

        $this->assertSame('coupon_exhausted', $this->reason(fn () => $this->enrol($this->student(null, 'Second'), $coupon->code)));
        $this->assertSame(1, DB::table('coupon_redemptions')->count());
    }

    public function test_offer_wide_cap_of_the_scheme_is_enforced_too(): void
    {
        $offer = $this->offer(['max_redemptions' => 1]);
        $a = $this->shared($offer, code: 'AAAA-1111');
        $b = $this->shared($offer, code: 'BBBB-2222');
        $this->enrol($this->student(), $a->code);

        $this->assertSame('discount_exhausted', $this->reason(fn () => $this->enrol($this->student(null, 'Second'), $b->code)));
    }

    public function test_personal_coupon_is_single_use_and_only_for_its_owner(): void
    {
        $offer = $this->offer(['one_per_student' => false]);
        $ali = $this->student(null, 'Ali');
        $bob = $this->student(null, 'Bob');
        $coupon = $this->personal($offer, $ali);

        $this->assertSame('coupon_not_yours', $this->reason(fn () => $this->enrol($bob, $coupon->code)));

        $this->enrol($ali, $coupon->code);
        $this->assertSame('coupon_exhausted', $this->reason(fn () => $this->enrol($ali, $coupon->code, $this->noSeat())));
    }

    public function test_expired_coupon_and_ended_offer_are_refused(): void
    {
        $offer = $this->offer();
        $old = $this->shared($offer, expires: '2027-02-15');
        $this->assertSame('coupon_expired', $this->reason(fn () => $this->enrol($this->student(), $old->code)));

        $ended = $this->offer(['name' => 'Old', 'valid_from' => '2026-10-01', 'valid_to' => '2027-02-10']);
        $c = $this->shared($ended);
        $this->assertSame('coupon_expired', $this->reason(fn () => $this->enrol($this->student(null, 'Z'), $c->code)));

        $future = $this->offer(['name' => 'Later', 'valid_from' => '2027-05-01', 'valid_to' => '2027-06-01']);
        $f = $this->shared($future);
        $this->assertSame('discount_expired', $this->reason(fn () => $this->enrol($this->student(null, 'Y'), $f->code)));
    }

    public function test_one_per_student_blocks_a_second_coupon_of_the_same_offer(): void
    {
        $offer = $this->offer();
        $one = $this->shared($offer, code: 'ONE1-AAAA');
        $two = $this->shared($offer, code: 'TWO2-BBBB');
        $s = $this->student();
        $this->enrol($s, $one->code);

        $this->assertSame('coupon_used_by_student', $this->reason(fn () => $this->enrol($s, $two->code, $this->noSeat())));

        // an offer with the rule switched off does not mind the same student coming back (checked on the guard: billing itself
        // refuses a second open enrolment in the same program)
        $open = $this->offer(['name' => 'Open', 'one_per_student' => false]);
        $c = $this->shared($open);
        $t = $this->student(null, 'Again');
        $this->enrol($t, $c->code);
        $this->as($this->branchA, fn () => \App\Services\Promotions\CouponGuard::resolve(['coupon_code' => $c->code, 'student_id' => $t->id, 'program_id' => $this->program->id, 'branch_id' => $this->branchA->id], \Carbon\CarbonImmutable::parse('2027-03-01'), false));
        $this->assertSame(1, DB::table('coupon_redemptions')->where('student_id', $t->id)->count());
    }

    public function test_branch_and_program_scope(): void
    {
        $other = $this->offer(['name' => 'B only', 'branch_ids' => [$this->branchB->id]]);
        $this->assertSame('coupon_branch', $this->reason(fn () => $this->enrol($this->student(), $this->shared($other)->code)));

        $elsewhere = $this->offer(['name' => 'Other program', 'program_ids' => [DB::table('programs')->where('company_id', $this->company->id)->where('code', '<>', 'TST')->value('id')]]);
        $this->assertSame('coupon_program', $this->reason(fn () => $this->enrol($this->student(null, 'P'), $this->shared($elsewhere)->code)));

        $mine = $this->offer(['name' => 'Mine', 'program_ids' => [$this->program->id], 'branch_ids' => [$this->branchA->id]]);
        $this->enrol($this->student(null, 'Q'), $this->shared($mine)->code);
        $this->assertSame(1, DB::table('coupon_redemptions')->count());
    }

    public function test_course_scope(): void
    {
        $courseOutside = DB::table('courses')->where('company_id', $this->company->id)->whereNotIn('code', ['T1', 'T2'])->value('id');
        $offer = $this->offer(['name' => 'Course', 'course_ids' => [$courseOutside]]);
        $this->assertSame('coupon_course', $this->reason(fn () => $this->enrol($this->student(), $this->shared($offer)->code)));

        $inside = $this->offer(['name' => 'Course in', 'course_ids' => [DB::table('courses')->where('company_id', $this->company->id)->where('code', 'T1')->value('id')]]);
        $this->enrol($this->student(null, 'C'), $this->shared($inside)->code);
        $this->assertSame(1, DB::table('coupon_redemptions')->count());
    }

    public function test_non_stackable_offer_refuses_another_discount_in_the_same_enrolment(): void
    {
        $offer = $this->offer();
        $coupon = $this->shared($offer);
        $other = DB::table('discount_schemes')->where('company_id', $this->company->id)->where('id', '<>', $offer->discount_scheme_id)->value('id');
        if ($other === null) {
            $this->markTestSkipped('no second scheme in the demo catalogue');
        }

        $this->assertSame('coupon_not_stackable', $this->reason(fn () => $this->enrol($this->student(), $coupon->code, ['discount_scheme_ids' => [$other]])));
    }

    public function test_paused_and_void_coupons_do_not_work(): void
    {
        $offer = $this->offer();
        $coupon = $this->shared($offer);
        $this->as($this->branchA, fn () => app(\App\Services\Promotions\OfferService::class)->pause($offer, true));
        $this->assertSame('coupon_inactive', $this->reason(fn () => $this->enrol($this->student(), $coupon->code)));

        $this->as($this->branchA, fn () => app(\App\Services\Promotions\OfferService::class)->pause($offer->fresh(), false));
        $this->as($this->branchA, fn () => app(\App\Services\Promotions\CouponService::class)->void($coupon->fresh()));
        $this->assertSame('coupon_inactive', $this->reason(fn () => $this->enrol($this->student(null, 'V'), $coupon->code)));
    }

    public function test_a_failed_enrolment_leaves_no_redemption(): void
    {
        $coupon = $this->shared($this->offer());
        $s = $this->student();

        // a seat that does not exist makes the enrolment fail after the coupon was resolved
        $this->assertNotSame('none', $this->reason(fn () => $this->enrol($s, $coupon->code, ['joining_date' => '2020-01-01'])));
        $this->assertSame(0, DB::table('coupon_redemptions')->count());

        $this->enrol($s, $coupon->code);
        $this->assertSame(1, DB::table('coupon_redemptions')->count());
    }

    public function test_unknown_code_still_gets_the_billing_message(): void
    {
        $this->assertSame('coupon_invalid', $this->reason(fn () => $this->enrol($this->student(), 'NOSUCH-CODE')));
    }
}
