<?php

namespace Tests\Feature\Promotions;

use App\Models\Promotions\Coupon;
use App\Models\Promotions\Offer;
use App\Models\Student\Student;
use App\Services\Promotions\CouponService;
use App\Services\Promotions\OfferService;
use App\Support\Rbac\DefaultRoles;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\Feature\Billing\BillingTestCase;

/** Promotions fixtures on top of the billing world ("today" is Monday 2027-03-01, program TST: registration 500, tuition 2 x 1000, diploma 300). */
abstract class PromotionsTestCase extends BillingTestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        DefaultRoles::sync();
    }

    /** @param array<string, mixed> $extra */
    protected function offer(array $extra = []): Offer
    {
        return $this->as($this->branchA, fn () => app(OfferService::class)->create($extra + [
            'name' => 'Spring 20', 'type' => 'percent', 'value' => 20, 'fee_kinds' => ['registration'],
            'valid_from' => '2027-02-01', 'valid_to' => '2027-04-30', 'one_per_student' => true, 'stackable' => false,
            'design' => 'classic', 'accent' => '#0A66C2',
        ]));
    }

    protected function shared(Offer $offer, ?int $max = null, ?string $expires = null, ?string $code = null): Coupon
    {
        return $this->as($this->branchA, fn () => app(CouponService::class)->shared($offer, $code, $max, $expires));
    }

    protected function personal(Offer $offer, Student $s): Coupon
    {
        return $this->as($this->branchA, fn () => app(CouponService::class)->personal($offer, 'student', $s->id, $s->first_name));
    }

    protected function contactFor(Student $s, bool $wa = true, bool $sms = false, bool $email = false): void
    {
        $now = now();
        DB::table('contact_points')->insert([
            'id' => (string) Str::uuid7(), 'company_id' => $this->company->id, 'student_id' => $s->id, 'kind' => 'mobile', 'value' => '+923001234567', 'is_primary' => true,
            'sms_opt_in' => $sms, 'whatsapp_opt_in' => $wa, 'email_opt_in' => false, 'is_active' => true, 'created_at' => $now, 'updated_at' => $now,
        ]);
        if ($email) {
            DB::table('contact_points')->insert([
                'id' => (string) Str::uuid7(), 'company_id' => $this->company->id, 'student_id' => $s->id, 'kind' => 'email', 'value' => 'x'.Str::random(5).'@example.test', 'is_primary' => true,
                'sms_opt_in' => false, 'whatsapp_opt_in' => false, 'email_opt_in' => true, 'is_active' => true, 'created_at' => $now, 'updated_at' => $now,
            ]);
        }
    }
}
